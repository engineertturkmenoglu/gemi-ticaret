<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Integrations\Actions\ScreenForSanctions;
use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Providers\FileSanctionsList;
use App\Domain\Integrations\Providers\NullSanctionsList;
use App\Domain\Integrations\Services\NameMatcher;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Vessel\Enums\VesselType;
use App\Models\Anomaly;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\IntegrationCall;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SanctionsScreening;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Screening records what a list said and when, a match blocks nothing, and the operations a matched party is on
 * raise an exception for a person. Clearing a match is a decision someone signs with a reason.
 */
final class SanctionsScreeningTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    private string $listPath;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 09:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->listPath = tempnam(sys_get_temp_dir(), 'sanctions').'.csv';
        file_put_contents($this->listPath, <<<'CSV'
            name,list,identifier,programme
            Aurora Maritime Ltd,OFAC SDN,,SHIPPING
            MV Nordic Star,EU consolidated,9876543,VESSEL
            Some Other Entity,OFAC SDN,1112223,OTHER
            CSV);
    }

    protected function tearDown(): void
    {
        @unlink($this->listPath);
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function useList(?string $path = null): void
    {
        $this->app->instance(SanctionsList::class, $path === null && $this->listPath === ''
            ? new NullSanctionsList
            : new FileSanctionsList($this->app->make(NameMatcher::class), $path ?? $this->listPath));
    }

    private function counterparty(string $name, ?string $registration = null): Counterparty
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Counterparty::factory()->create([
            'name' => $name, 'registration_number' => $registration,
        ]));
    }

    private function screen(Counterparty|Vessel $subject): SanctionsScreening
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => $this->app->make(ScreenForSanctions::class)($subject, $this->owner));
    }

    #[Test]
    public function a_clean_result_is_recorded_as_carefully_as_a_match(): void
    {
        $this->useList();
        $clean = $this->counterparty('Mediterranean Coal Trading');

        $screening = $this->screen($clean);

        $this->assertSame([ScreeningOutcome::Clear, 0, 'file'], [$screening->outcome, $screening->match_count, $screening->provider]);
        $this->assertSame(12, mb_strlen($screening->list_version), 'The list digest is the version on the record.');
        $this->assertSame($this->owner->id, $screening->screened_by_user_id);

        $this->actingAs($this->owner)->get("/counterparties/{$clean->ulid}")->assertOk()
            ->assertSee('data-screening="clear"', false)
            ->assertSee(__('integrations.screening_outcomes.clear'));
    }

    #[Test]
    public function names_match_through_legal_forms_and_identifiers_match_exactly(): void
    {
        $this->useList();

        // "Aurora Maritime" against "Aurora Maritime Ltd": the legal form carries no identifying weight.
        $owners = $this->counterparty('Aurora Maritime');
        $screening = $this->screen($owners);
        $this->assertSame([ScreeningOutcome::Hit, 1], [$screening->outcome, $screening->match_count]);
        $this->assertSame(['Aurora Maritime Ltd', 'OFAC SDN', 'name_contained'], [
            $screening->matches()[0]->name, $screening->matches()[0]->list, $screening->matches()[0]->reason,
        ]);

        // A different name with a listed registration number is still a match.
        $byNumber = $this->counterparty('Entirely Unrelated Trading', '111-2223');
        $this->assertSame('identifier', $this->screen($byNumber)->matches()[0]->reason);

        // A vessel matches on its IMO number.
        $vessel = $this->tenant()->runForCompany($this->atlas, fn () => Vessel::query()->create([
            'name' => 'MV Something Else', 'vessel_type' => VesselType::BulkCarrier, 'imo_number' => '9876543',
        ]));
        $this->assertSame([ScreeningOutcome::Hit, 'identifier'], [$this->screen($vessel)->outcome, $this->screen($vessel)->matches()[0]->reason]);

        // A name that merely shares a common word is not a match.
        $this->assertSame(ScreeningOutcome::Clear, $this->screen($this->counterparty('Aurora Freight Forwarding'))->outcome);
    }

    #[Test]
    public function a_match_raises_an_exception_on_the_operations_that_party_is_on_and_blocks_nothing(): void
    {
        $this->useList();
        $supplier = $this->counterparty('Aurora Maritime');

        $operation = $this->tenant()->runForCompany($this->atlas, function () use ($supplier): Operation {
            [$coal, $taranto, $iskenderun] = [
                Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole(),
            ];
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill([
                'reference' => 'OP-SANCTION', 'status' => OperationStatus::Discharging,
                'status_changed_at' => now(), 'supplier_id' => $supplier->id,
            ])->save();

            return $operation;
        });

        $screening = $this->screen($supplier);
        $this->assertSame(ScreeningOutcome::Hit, $screening->outcome);

        $anomaly = $this->tenant()->runForCompany($this->atlas, function () use ($operation) {
            $this->app->make(SyncAnomalies::class)($operation);

            return Anomaly::query()->where('rule', AnomalyRule::SanctionsHit)->sole();
        });
        $this->assertSame([AnomalySeverity::Critical, $operation->id], [$anomaly->severity, $anomaly->operation_id]);
        $this->assertStringContainsString('Aurora Maritime', $anomaly->description());

        // Nothing about the operation or the party is blocked or changed.
        $this->assertSame(OperationStatus::Discharging, $operation->fresh()?->status);
        $this->actingAs($this->owner)->get("/operations/{$operation->ulid}")->assertOk();

        // Cleared with a reason, the exception goes away on the next detection.
        $this->actingAs($this->owner)->from("/counterparties/{$supplier->ulid}")
            ->post("/sanctions-screenings/{$screening->ulid}/clear", ['reason' => 'Same name, different company: registration and country differ.'])
            ->assertSessionHas('status', __('integrations.screening.cleared'));

        $this->tenant()->runForCompany($this->atlas, function () use ($operation): void {
            $this->app->make(SyncAnomalies::class)($operation);
            $this->assertSame(0, Anomaly::query()->where('rule', AnomalyRule::SanctionsHit)->active()->count());
        });

        $this->actingAs($this->owner)->get("/counterparties/{$supplier->ulid}")->assertOk()
            ->assertSee('data-cleared', false)
            ->assertSee('registration and country differ');
    }

    #[Test]
    public function clearing_needs_a_reason_and_the_integrations_right(): void
    {
        $this->useList();
        $supplier = $this->counterparty('Aurora Maritime');
        $screening = $this->screen($supplier);

        $this->actingAs($this->owner)->from("/counterparties/{$supplier->ulid}")
            ->post("/sanctions-screenings/{$screening->ulid}/clear", ['reason' => 'looks ok'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(ScreeningOutcome::Hit, $screening->fresh()?->outcome);

        $admin = $this->memberWithRole($this->atlas, SystemRole::Administrator);
        $this->actingAs($admin)->post("/counterparties/{$supplier->ulid}/screen")->assertForbidden();
        $this->actingAs($admin)->post("/sanctions-screenings/{$screening->ulid}/clear", ['reason' => 'A perfectly good reason here.'])->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->post("/sanctions-screenings/{$screening->ulid}/clear", ['reason' => 'Not my screening at all.'])->assertNotFound();
    }

    #[Test]
    public function with_no_list_configured_nothing_is_screened_and_the_screen_says_so(): void
    {
        $this->app->instance(SanctionsList::class, new NullSanctionsList);
        $party = $this->counterparty('Aurora Maritime');

        try {
            $this->screen($party);
            $this->fail('An unconfigured list must not report a clean result.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.not_configured', $failure->reasonKey);
        }

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $this->assertSame(0, SanctionsScreening::query()->count(), 'A screening that never happened is not recorded as clean.');
            $this->assertSame(1, IntegrationCall::query()->where('integration', ScreenForSanctions::INTEGRATION)->count());
        });

        $this->actingAs($this->owner)->get("/counterparties/{$party->ulid}")->assertOk()
            ->assertSee('data-never-screened', false)
            ->assertSee(__('integrations.screening.no_list'))
            ->assertDontSee('data-screen', false);
    }
}
