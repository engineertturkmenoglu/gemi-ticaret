<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Exceptions\AuditLogImmutable;
use App\Domain\Audit\Services\AuditChainVerifier;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use App\Models\AuditChainHead;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private AuditLogger $audit;

    private AuditChainVerifier $verifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->audit = app(AuditLogger::class);
        $this->verifier = app(AuditChainVerifier::class);
    }

    #[Test]
    public function entries_form_a_gapless_hash_chain_per_company(): void
    {
        $company = Company::factory()->create();
        $chain = AuditChainHead::keyFor($company->id);

        $this->tenant()->runForCompany($company, function (): void {
            $this->audit->record(AuditEvent::RoleCreated, new: ['name' => 'Planner']);
        });

        $entries = $this->entries($chain);

        // Company creation (Auditable) + the explicit event.
        $this->assertSame([1, 2], array_column($entries, 'sequence'));
        $this->assertSame(AuditChainHead::GENESIS_HASH, $entries[0]['previous_hash']);
        $this->assertSame($entries[0]['hash'], $entries[1]['previous_hash']);
        $this->assertTrue($this->verifier->verifyChain($chain)->valid);
    }

    #[Test]
    public function events_without_a_tenant_go_to_the_platform_chain(): void
    {
        $log = $this->audit->record(AuditEvent::AuthLoginFailed, metadata: ['email' => 'x@example.com']);

        $this->assertNull($log->company_id);
        $this->assertSame(AuditChainHead::PLATFORM_CHAIN, $log->chain_key);
        $this->assertTrue($this->verifier->verifyChain(AuditChainHead::PLATFORM_CHAIN)->valid);
    }

    #[Test]
    public function sensitive_attributes_are_redacted(): void
    {
        $log = $this->audit->record(AuditEvent::ModelUpdated, old: ['password' => 'old-hash', 'name' => 'A'], new: ['password' => 'new-hash', 'two_factor_secret' => 's3cr3t', 'name' => 'B']);

        $stored = $this->tenant()->runAsSystem(fn () => AuditLog::query()->findOrFail($log->id));

        $this->assertEquals(['password' => '[redacted]', 'name' => 'A'], $stored->old_values);
        $this->assertSame('[redacted]', $stored->new_values['two_factor_secret'] ?? null);
        $this->assertStringNotContainsString('s3cr3t', (string) json_encode($stored->new_values));
    }

    #[Test]
    public function auditable_models_record_before_and_after_values(): void
    {
        $company = Company::factory()->create(['name' => 'Atlas']);
        $company->update(['name' => 'Atlas Commodities']);

        $update = $this->tenant()->runForCompany($company, fn () => AuditLog::query()->where('event', AuditEvent::ModelUpdated)->sole());

        $this->assertSame(['name' => 'Atlas'], $update->old_values);
        $this->assertSame(['name' => 'Atlas Commodities'], $update->new_values);
        $this->assertSame($company->getMorphClass(), $update->subject_type);
    }

    #[Test]
    public function an_audit_entry_exists_only_if_the_business_transaction_commits(): void
    {
        $company = Company::factory()->create();
        $before = $this->countChain(AuditChainHead::keyFor($company->id));

        try {
            DB::transaction(function () use ($company): void {
                $company->update(['name' => 'Rolled back']);
                throw new RuntimeException('business rule failed');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame($before, $this->countChain(AuditChainHead::keyFor($company->id)));
        $this->assertTrue($this->verifier->verifyChain(AuditChainHead::keyFor($company->id))->valid);
    }

    #[Test]
    public function eloquent_refuses_to_modify_or_delete_entries(): void
    {
        $log = $this->audit->record(AuditEvent::AuthLogin);

        try {
            $this->tenant()->runAsSystem(fn () => $log->forceFill(['reason' => 'edited'])->save());
            $this->fail('Update should be refused.');
        } catch (AuditLogImmutable) {
        }

        $this->expectException(AuditLogImmutable::class);
        $this->tenant()->runAsSystem(fn () => $log->delete());
    }

    #[Test]
    public function the_database_rejects_updates_and_deletes(): void
    {
        $log = $this->audit->record(AuditEvent::AuthLogin);

        foreach ([
            fn () => DB::table('audit_logs')->where('id', $log->id)->update(['reason' => 'back-dated']),
            fn () => DB::table('audit_logs')->where('id', $log->id)->delete(),
        ] as $tamper) {
            try {
                $tamper();
                $this->fail('The database accepted a modification of audit_logs.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
    }

    #[Test]
    public function the_verifier_detects_an_altered_entry(): void
    {
        [$chain, $entries] = $this->chainWithEntries(3);
        $entries[1]->setRawAttributes(array_merge($entries[1]->getAttributes(), ['reason' => 'quietly edited']));

        $result = $this->verifier->verifyEntries($chain, $entries);

        $this->assertFalse($result->valid);
        $this->assertSame($entries[1]->sequence, $result->brokenAtSequence);
    }

    #[Test]
    public function the_verifier_detects_a_removed_entry(): void
    {
        [$chain, $entries] = $this->chainWithEntries(3);
        unset($entries[1]);

        $result = $this->verifier->verifyEntries($chain, $entries);

        $this->assertFalse($result->valid);
        $this->assertSame('missing or reordered entry', $result->problem);
    }

    #[Test]
    public function the_verifier_detects_a_forged_entry_with_recomputed_links(): void
    {
        [$chain, $entries] = $this->chainWithEntries(2);
        // An attacker without the HMAC key re-links using a plain SHA-256.
        $forged = $entries[1];
        $forged->setRawAttributes(array_merge($forged->getAttributes(), [
            'new_values' => json_encode(['amount' => '999999.0000']),
            'hash' => hash('sha256', 'forged'),
        ]));

        $this->assertFalse($this->verifier->verifyEntries($chain, $entries)->valid);
    }

    #[Test]
    public function the_verifier_detects_a_truncated_chain_tail(): void
    {
        [$chain] = $this->chainWithEntries(2);
        // Simulates deleting the newest entry: the head still remembers it.
        DB::table('audit_chain_heads')->where('chain_key', $chain)->increment('last_sequence');

        $this->assertFalse($this->verifier->verifyChain($chain)->valid);
        $this->artisan('cargoflow:audit-verify')->assertFailed();
    }

    #[Test]
    public function the_verify_command_succeeds_on_intact_chains(): void
    {
        $this->chainWithEntries(3);
        $this->audit->record(AuditEvent::AuthLoginFailed);

        $this->artisan('cargoflow:audit-verify')->assertSuccessful();
    }

    #[Test]
    public function audit_entries_are_tenant_isolated(): void
    {
        $atlas = Company::factory()->create();
        $rival = Company::factory()->create();
        $this->tenant()->runForCompany($rival, function (): void {
            $this->audit->record(AuditEvent::RoleCreated, new: ['name' => 'Rival secret role']);
        });

        $visible = $this->tenant()->runForCompany($atlas, fn () => AuditLog::query()->get());

        $this->assertNotEmpty($visible);
        $this->assertSame([$atlas->id], $visible->pluck('company_id')->unique()->values()->all());
        $this->assertStringNotContainsString('Rival secret role', $visible->toJson());

        $this->expectException(TenantContextMissing::class);
        AuditLog::query()->count();
    }

    #[Test]
    public function switching_company_is_audited_on_the_target_company_chain(): void
    {
        [$first, $user] = $this->companyWithMember();
        $second = Company::factory()->create();
        $this->addMember($second, $user);

        $this->actingAs($user)->post(route('companies.switch'), ['company' => $second->ulid])->assertRedirect();

        $entry = $this->tenant()->runForCompany($second, fn () => AuditLog::query()->where('event', AuditEvent::CompanySwitched)->sole());
        $this->assertSame($user->id, $entry->actor_user_id);
        $this->assertInstanceOf(User::class, $entry->actor);
    }

    /**
     * @return array{0: string, 1: array<int, AuditLog>}
     */
    private function chainWithEntries(int $extra): array
    {
        $company = Company::factory()->create();

        $this->tenant()->runForCompany($company, function () use ($extra): void {
            for ($i = 0; $i < $extra; $i++) {
                $this->audit->record(AuditEvent::ModelUpdated, old: ['qty' => (string) $i], new: ['qty' => (string) ($i + 1), 'nested' => ['b' => 1, 'a' => [3, 2]]]);
            }
        });

        $chain = AuditChainHead::keyFor($company->id);
        $entries = $this->tenant()->runAsSystem(fn () => AuditLog::query()->where('chain_key', $chain)->orderBy('sequence')->get()->all());

        return [$chain, $entries];
    }

    /**
     * @return list<array{sequence: int, previous_hash: string, hash: string}>
     */
    private function entries(string $chain): array
    {
        /** @var list<array{sequence: int, previous_hash: string, hash: string}> */
        return DB::table('audit_logs')->where('chain_key', $chain)->orderBy('sequence')
            ->get(['sequence', 'previous_hash', 'hash'])
            ->map(fn (object $row): array => (array) $row)->all();
    }

    private function countChain(string $chain): int
    {
        return DB::table('audit_logs')->where('chain_key', $chain)->count();
    }
}
