<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Providers\FakeAiProvider;
use App\Domain\Intelligence\Services\ExtractContractTerms;
use App\Models\AiProposal;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A model reads a charter party and proposes terms; a person confirms them one by one. Until then the
 * contract is untouched, and a proposed value that is not quoted or not of the right type never even reaches
 * the review screen.
 */
final class ContractExtractionTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private Contract $charter;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 10:00:00', 'UTC'));
        Storage::fake('documents');
        $this->atlas = Company::factory()->create();
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);

        $this->charter = $this->tenant()->runForCompany($this->atlas, function (): Contract {
            $owner = Counterparty::factory()->create(['name' => 'Aurora Maritime']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $owner->id, 'type' => CounterpartyType::Shipowner])->save();

            return app(SaveContract::class)(new ContractData(
                type: ContractType::VoyageCharter, reference: 'CP-AI-1', status: ContractStatus::Active, counterparty: $owner,
                laytimeBasis: LaytimeBasis::Shinc, laytimeAllowedHours: '48', noticeTimeHours: 6,
            ));
        });

        $this->actingAs($this->commercial)->from("/contracts/{$this->charter->ulid}")->post('/documents', [
            'documentable_type' => 'contract',
            'documentable' => $this->charter->ulid,
            'document_type' => 'charter_party',
            'file' => UploadedFile::fake()->createWithContent('cp-aurora.txt',
                "CHARTER PARTY\nLaytime: 72 running hours SHINC.\nDemurrage USD 12,500 per day pro rata.\nClaims to be presented within 90 days of completion of discharge.\n"),
        ])->assertSessionHasNoErrors();

        $this->document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->latest('id')->sole());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function enable(FakeAiProvider $provider): void
    {
        config(['cargoflow.ai.enabled' => true, 'cargoflow.ai.monthly_budget_usd' => '50']);
        $this->app->instance(AiProvider::class, $provider);
    }

    private function answer(): string
    {
        // Four usable terms, and four the review screen must never see: no quote, wrong type,
        // an unknown column, and a term the document does not state.
        return json_encode(['fields' => [
            ['path' => 'laytime_allowed_hours', 'value' => '72', 'quote' => 'Laytime: 72 running hours SHINC.'],
            ['path' => 'demurrage_rate_per_day', 'value' => '12500', 'quote' => 'Demurrage USD 12,500 per day pro rata.'],
            ['path' => 'demurrage_currency', 'value' => 'usd', 'quote' => 'Demurrage USD 12,500 per day pro rata.'],
            ['path' => 'claim_time_bar_days', 'value' => '90', 'quote' => 'Claims to be presented within 90 days'],
            ['path' => 'laycan_start', 'value' => '2026-10-01', 'quote' => 'Laycan 1-10 October 2026.'],
            ['path' => 'notice_time_hours', 'value' => 'about twelve', 'quote' => 'Notice time as customary'],
            ['path' => 'quantity', 'value' => '18500', 'quote' => ''],
            ['path' => 'master_name', 'value' => 'Captain Nemo', 'quote' => 'Master: Nemo'],
        ]], JSON_THROW_ON_ERROR);
    }

    private function extract(): TestResponse
    {
        return $this->actingAs($this->commercial)->from("/contracts/{$this->charter->ulid}")
            ->post("/contracts/{$this->charter->ulid}/term-proposals", ['document' => $this->document->ulid]);
    }

    private function proposal(): AiProposal
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => AiProposal::query()->with('fields')->latest('id')->sole());
    }

    #[Test]
    public function only_typed_and_quoted_values_become_a_proposal_and_the_contract_is_untouched(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith($this->answer());
        $this->enable($provider);

        $this->extract()->assertRedirect();
        $proposal = $this->proposal();

        $this->assertSame([AiPurpose::ExtractContract, ProposalStatus::Pending, ExtractContractTerms::PROMPT_VERSION], [
            $proposal->purpose, $proposal->status, $proposal->prompt_version,
        ]);
        $this->assertSame(['laytime_allowed_hours', 'demurrage_rate_per_day', 'demurrage_currency', 'claim_time_bar_days', 'laycan_start'],
            $proposal->fields->pluck('path')->all(), 'Unquoted, mistyped and unknown fields are dropped.');

        $laytime = $proposal->fields->firstWhere('path', 'laytime_allowed_hours');
        $this->assertSame(['72', '48.00', ProposalFieldStatus::Pending], [$laytime?->proposed_value, $laytime?->current_value, $laytime?->status]);
        $this->assertStringContainsString('72 running hours', (string) $laytime?->quote);
        $this->assertSame('USD', $proposal->fields->firstWhere('path', 'demurrage_currency')?->proposed_value, 'Values are normalised, not echoed.');

        // Nothing has been written to the contract.
        $this->assertSame(['48.00', 6, null], [
            $this->charter->fresh()?->laytime_allowed_hours, $this->charter->fresh()?->notice_time_hours, $this->charter->fresh()?->demurrage_rate_per_day,
        ]);

        // The document itself went to the provider, with the closed list of paths in the instructions.
        $this->assertSame('cp-aurora.txt', $provider->prompts[0]->attachment?->name);
        $this->assertStringContainsString('72 running hours', (string) $provider->prompts[0]->attachment?->contents);
        $this->assertStringContainsString('laytime_allowed_hours', $provider->prompts[0]->system);
        $this->assertStringNotContainsString('master_name', $provider->prompts[0]->system);

        $this->actingAs($this->commercial)->get("/ai-proposals/{$proposal->ulid}")->assertOk()
            ->assertSee('data-proposal-field="laytime_allowed_hours"', false)
            ->assertSee('Laytime: 72 running hours SHINC.')
            ->assertSee(__('ai.terms.demurrage_rate_per_day'))
            ->assertSee('data-proposal-status="pending"', false);
    }

    #[Test]
    public function every_field_is_decided_before_the_accepted_values_are_written_through_the_contract_action(): void
    {
        $this->enable((new FakeAiProvider)->answerWith($this->answer()));
        $this->extract();
        $proposal = $this->proposal();
        $field = fn (string $path) => $proposal->fields->firstWhere('path', $path);

        // Applying before looking at everything is refused.
        $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post("/ai-proposals/{$proposal->ulid}/apply")->assertSessionHasErrors(['ai' => __('ai.errors.fields_pending')]);

        // Accept as read, accept an edit, and reject with a reason.
        $decide = fn (string $path, array $payload) => $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post('/ai-proposal-fields/'.$field($path)->ulid, $payload)->assertSessionHasNoErrors();
        $decide('laytime_allowed_hours', ['decision' => 'accept', 'value' => '84']);
        $decide('demurrage_rate_per_day', ['decision' => 'accept', 'value' => '12500']);
        $decide('demurrage_currency', ['decision' => 'accept', 'value' => 'USD']);
        $decide('laycan_start', ['decision' => 'reject', 'reason' => 'The addendum moves the laycan; check before writing.']);
        $decide('claim_time_bar_days', ['decision' => 'reject', 'reason' => 'Not sure the addendum keeps 90 days.']);

        // The contract's own rules apply to a confirmed set exactly as they do to typing: demurrage terms
        // without a time bar are refused, and the proposal stays open.
        $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post("/ai-proposals/{$proposal->ulid}/apply")->assertSessionHasErrors(['ai' => __('contracts.errors.time_bar_required')]);
        $this->assertSame(ProposalStatus::Pending, $this->proposal()->status);
        $decide('claim_time_bar_days', ['decision' => 'accept', 'value' => '90']);

        $edited = $this->tenant()->runForCompany($this->atlas, fn () => $proposal->fields()->where('path', 'laytime_allowed_hours')->sole());
        $this->assertSame(['84', '72', ProposalFieldStatus::Accepted, $this->commercial->id], [
            $edited->accepted_value, $edited->proposed_value, $edited->status, $edited->decided_by_user_id,
        ]);

        // A value of the wrong kind is refused even when a person types it.
        $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post('/ai-proposal-fields/'.$field('demurrage_currency')->ulid, ['decision' => 'accept', 'value' => 'dollars'])
            ->assertSessionHasErrors();

        $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post("/ai-proposals/{$proposal->ulid}/apply")
            ->assertRedirect("/contracts/{$this->charter->ulid}")
            ->assertSessionHas('status', __('ai.proposal.applied', ['count' => 4]));

        // The confirmed values — the edit, not the proposal — are on the contract; the rejected one is not.
        $contract = $this->charter->fresh();
        $this->assertSame(['84.00', '12500.0000', 'USD', 90], [
            $contract?->laytime_allowed_hours, $contract?->demurrage_rate_per_day, $contract?->demurrage_currency, $contract?->claim_time_bar_days,
        ]);
        $this->assertNull($contract?->laycan_start, 'A rejected value is not written.');
        $this->assertSame(6, $contract?->notice_time_hours, 'Terms nobody proposed are left alone.');

        $applied = $this->tenant()->runForCompany($this->atlas, fn () => AiProposal::query()->sole());
        $this->assertSame([ProposalStatus::Applied, $this->commercial->id], [$applied->status, $applied->applied_by_user_id]);

        // A finished proposal cannot be applied or edited again.
        $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post("/ai-proposals/{$proposal->ulid}/apply")->assertSessionHasErrors(['ai' => __('ai.errors.proposal_closed')]);
    }

    #[Test]
    public function a_proposal_can_be_discarded_and_leaves_the_contract_alone(): void
    {
        $this->enable((new FakeAiProvider)->answerWith($this->answer()));
        $this->extract();
        $proposal = $this->proposal();

        $this->actingAs($this->commercial)->from("/ai-proposals/{$proposal->ulid}")
            ->post("/ai-proposals/{$proposal->ulid}/discard", ['reason' => 'Wrong version of the charter party.'])
            ->assertRedirect("/contracts/{$this->charter->ulid}")
            ->assertSessionHas('status', __('ai.proposal.discarded'));

        $this->assertSame('48.00', $this->charter->fresh()?->laytime_allowed_hours);
        $this->assertSame(ProposalStatus::Discarded, $this->proposal()->status);
        $this->actingAs($this->commercial)->get("/contracts/{$this->charter->ulid}")->assertOk()->assertDontSee('data-open-proposal', false);
    }

    #[Test]
    public function an_answer_with_nothing_usable_makes_no_proposal_and_says_so(): void
    {
        $this->enable((new FakeAiProvider)->answerWith('I could not read that document clearly, but laytime is usually 72 hours.'));
        $this->extract()->assertRedirect("/contracts/{$this->charter->ulid}")
            ->assertSessionHasErrors(['ai' => __('ai.proposal.nothing_found')]);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, AiProposal::query()->where('status', ProposalStatus::Pending)->count()));
    }

    #[Test]
    public function proposing_and_confirming_are_separate_rights_and_stay_inside_the_tenant(): void
    {
        $this->enable((new FakeAiProvider)->answerWith($this->answer()));
        $this->extract();
        $proposal = $this->proposal();
        $field = $proposal->fields->first();

        // Reading an operation's AI is not the same as confirming a contract term.
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $this->actingAs($finance)->post("/contracts/{$this->charter->ulid}/term-proposals", ['document' => $this->document->ulid])->assertForbidden();
        $this->actingAs($finance)->post('/ai-proposal-fields/'.$field->ulid, ['decision' => 'accept'])->assertForbidden();

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get("/ai-proposals/{$proposal->ulid}")->assertOk()->assertDontSee('data-accept', false);
        $this->actingAs($operations)->post("/ai-proposals/{$proposal->ulid}/apply")->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/ai-proposals/{$proposal->ulid}")->assertNotFound();
        $this->actingAs($intruder)->post("/ai-proposals/{$proposal->ulid}/apply")->assertNotFound();
        $this->assertSame(ProposalStatus::Pending, $this->proposal()->status);
    }
}
