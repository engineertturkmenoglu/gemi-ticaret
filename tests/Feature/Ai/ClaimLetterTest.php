<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Providers\FakeAiProvider;
use App\Domain\Intelligence\Providers\NullAiProvider;
use App\Domain\Intelligence\Services\CaseFactPack;
use App\Domain\Intelligence\Services\DraftClaimLetter;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\AiInterpretation;
use App\Models\CaseFile;
use App\Models\CaseNote;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A claim letter is drafted from the claim's own facts and sent by a person. A draft containing a figure the
 * records do not support is refused — a letter is the one place an invented number would leave the building.
 */
final class ClaimLetterTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private CaseFile $claim;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 09:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'Europe/Istanbul']);
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->claim = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): CaseFile {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-LETTER', 'title' => 'MV Aurora — steam coal', 'status' => OperationStatus::Completed, 'status_changed_at' => now()])->save();

            $carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $carrier->id, 'type' => CounterpartyType::Carrier])->save();

            return app(OpenCase::class)($this->commercial, $operation, new CaseData(
                type: CaseType::CarrierLoss, title: 'Short delivery on 31 AL 1', currency: 'USD',
                description: 'Destination weighbridge 1.240 t below the port weight.',
                counterparty: $carrier, amountDetected: '171.8250', amountClaimed: '171.8250',
                quantity: Quantity::of('1.24', UnitOfMeasure::MetricTonne), direction: ClaimDirection::Receivable,
                timeBarOn: CarbonImmutable::parse('2026-09-26', 'UTC'),
            ));
        });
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

    private function answer(string $body): string
    {
        return json_encode(['subject' => 'Claim CASE-2026-0001 — short delivery', 'body' => $body], JSON_THROW_ON_ERROR);
    }

    private function goodLetter(): string
    {
        return "[Name],\n\nWe claim $171.83 from Anadolu Lojistik for a shortage of 1.240 t on operation OP-LETTER. "
            ."Please respond within 14 days.\n\n[Signature]";
    }

    #[Test]
    public function the_facts_are_the_claims_own_records(): void
    {
        $pack = $this->tenant()->runForCompany($this->atlas, fn () => app(CaseFactPack::class)->for($this->claim));
        $byKey = [];
        foreach ($pack->facts as $fact) {
            $byKey[$fact->key] = $fact;
        }

        $this->assertSame('Anadolu Lojistik', $byKey['claim.counterparty']->value);
        $this->assertSame('$171.83', $byKey['amount.claimed']->value);
        $this->assertSame('1.240 t', $byKey['quantity.at_stake']->value);
        $this->assertSame('2026-09-26', $byKey['claim.time_bar']->value);
        $this->assertTrue($byKey['amount.agreed']->isMissing(), 'Nothing has been agreed, and the letter must not pretend otherwise.');
        $this->assertTrue($byKey['correspondence.so_far']->isMissing());
        $this->assertNotSame([], $pack->missing());
    }

    #[Test]
    public function a_draft_is_written_from_the_facts_and_saved_only_when_a_person_saves_it(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith($this->answer($this->goodLetter()));
        $this->enable($provider);

        $this->actingAs($this->commercial)->from("/cases/{$this->claim->ulid}")
            ->post("/cases/{$this->claim->ulid}/letter-draft")->assertSessionHas('status', __('ai.letter.drafted'));

        $draft = $this->tenant()->runForCompany($this->atlas, fn () => AiInterpretation::query()->sole());
        $this->assertSame([AiPurpose::ClaimLetter, DraftClaimLetter::PROMPT_VERSION, $this->claim->id], [
            $draft->purpose, $draft->prompt_version, $draft->case_file_id,
        ]);
        $this->assertStringContainsString('$171.83', $draft->body);
        $this->assertStringContainsString('Claim facts:', $provider->prompts[0]->user);
        $this->assertStringContainsString('Never introduce', $provider->prompts[0]->system);

        // A draft is not correspondence: nothing has been recorded against the claim yet.
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0,
            CaseNote::query()->where('case_file_id', $this->claim->id)->where('kind', CaseNoteKind::Correspondence)->count()));

        $this->actingAs($this->commercial)->get("/cases/{$this->claim->ulid}")->assertOk()
            ->assertSee('data-letter-body', false)
            ->assertSee('Anadolu Lojistik');

        // What a person saves is what is recorded — their edit, not the model's text.
        $edited = str_replace('within 14 days', 'by 24 September 2026', $this->goodLetter()).' [Our ref ATL-CL-9]';
        $this->actingAs($this->commercial)->from("/cases/{$this->claim->ulid}")
            ->post("/cases/{$this->claim->ulid}/letter", ['body' => $edited, 'external_reference' => 'ATL-CL-9'])
            ->assertSessionHas('status', __('ai.letter.saved'));

        $note = $this->tenant()->runForCompany($this->atlas, fn () => CaseNote::query()
            ->where('case_file_id', $this->claim->id)->where('kind', CaseNoteKind::Correspondence)->sole());
        $this->assertSame(['out', 'ATL-CL-9'], [$note->direction, $note->external_reference]);
        $this->assertStringContainsString('by 24 September 2026', $note->body);
        $this->assertSame('2026-09-17', $note->occurred_on->toDateString());
    }

    #[Test]
    public function a_draft_with_a_figure_the_records_do_not_support_is_refused(): void
    {
        $invented = "[Name],\n\nWe claim $4,250.00 from Anadolu Lojistik for a shortage of 31.500 t.\n\n[Signature]";
        $this->enable((new FakeAiProvider)->answerWith($this->answer($invented)));

        $this->actingAs($this->commercial)->from("/cases/{$this->claim->ulid}")
            ->post("/cases/{$this->claim->ulid}/letter-draft")
            ->assertSessionHasErrors('ai');
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, AiInterpretation::query()->count()));

        // The guard itself: supported figures pass, invented ones are named, and counting is left alone.
        $pack = $this->tenant()->runForCompany($this->atlas, fn () => app(CaseFactPack::class)->for($this->claim));
        $drafter = $this->app->make(DraftClaimLetter::class);
        $this->assertSame([], $drafter->unsupportedFigures($this->goodLetter(), $pack));
        $this->assertSame(['4,250.00', '31.500'], $drafter->unsupportedFigures($invented, $pack));
        $this->assertSame([], $drafter->unsupportedFigures('Please reply within 14 days under clause 8.', $pack));
        $this->assertSame([], $drafter->unsupportedFigures('The shortage was 1,240.000 kg', $pack), 'Separators and trailing zeros are the same figure.');
    }

    #[Test]
    public function the_claim_screen_works_with_ai_off_and_drafting_needs_the_ai_right(): void
    {
        config(['cargoflow.ai.enabled' => false]);
        $this->app->instance(AiProvider::class, new NullAiProvider);

        $this->actingAs($this->commercial)->get("/cases/{$this->claim->ulid}")->assertOk()
            ->assertSee('data-ai-off', false)
            ->assertDontSee('data-letter-body', false);
        $this->actingAs($this->commercial)->from("/cases/{$this->claim->ulid}")
            ->post("/cases/{$this->claim->ulid}/letter-draft")->assertSessionHasErrors(['ai' => __('ai.errors.disabled')]);

        // Recording correspondence never depended on AI.
        $this->actingAs($this->commercial)->from("/cases/{$this->claim->ulid}")
            ->post("/cases/{$this->claim->ulid}/letter", ['body' => str_repeat('We claim the shortage. ', 3)])
            ->assertSessionHas('status', __('ai.letter.saved'));

        $logistics = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->actingAs($logistics)->post("/cases/{$this->claim->ulid}/letter-draft")->assertForbidden();
        $this->actingAs($logistics)->post("/cases/{$this->claim->ulid}/letter", ['body' => str_repeat('No rights here. ', 3)])->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->post("/cases/{$this->claim->ulid}/letter-draft")->assertNotFound();
    }
}
