<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\Providers\FakeAiProvider;
use App\Domain\Intelligence\Providers\NullAiProvider;
use App\Domain\Intelligence\Services\ExplainOperation;
use App\Domain\Intelligence\Services\OperationFactPack;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\AiInteraction;
use App\Models\AiInterpretation;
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
 * "Explain this operation" reads deterministic facts and nothing else. The facts are always on screen, the
 * reading has to cite them, and the same facts reuse the stored answer instead of paying for a new one.
 */
final class ExplainOperationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operator;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->operator = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-AI', 'title' => 'MV Test — steam coal', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            app(RecordVesselFigure::class)($this->operator, $operation, new VesselFigureData(
                VesselFigureKind::BillOfLading, '1000', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-10 08:00', 'UTC'), DataConfidence::Confirmed));

            $carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $carrier->id, 'type' => CounterpartyType::Carrier])->save();
            $load = app(RecordTruckLoad::class);
            foreach ([['31 AL 1', '30'], ['31 AL 2', '31']] as $i => [$plate, $tonnes]) {
                $load($this->operator, $operation, new TruckLoadData($plate, WeighbridgeReading::from(null, null, $tonnes, UnitOfMeasure::MetricTonne),
                    CarbonImmutable::parse('2026-09-16 06:00', 'UTC')->addHours($i), carrier: $carrier));
            }

            return $operation;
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

    private function pack(): FactPack
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(OperationFactPack::class)->for($this->operation->fresh()));
    }

    #[Test]
    public function the_fact_pack_is_deterministic_and_states_what_is_missing(): void
    {
        $pack = $this->pack();
        $byKey = [];
        foreach ($pack->facts as $fact) {
            $byKey[$fact->key] = $fact;
        }

        $this->assertSame('OP-AI — MV Test — steam coal', $byKey['operation.reference']->value);
        $this->assertSame('1,000.000 t', $byKey['quantity.reference']->value);
        $this->assertSame(DataConfidence::Confirmed, $byKey['quantity.reference']->confidence);
        $this->assertSame('61.000 t', $byKey['quantity.delivered']->value, '30 + 31 tonnes weighed at the port.');
        $this->assertSame('6.1 %', $byKey['progress.pct']->value);
        $this->assertSame('939.000 t', $byKey['progress.remaining']->value);
        $this->assertSame('2', $byKey['trips.total']->value);

        // Nothing has been sold or invoiced yet, and there is no laytime calculation: said, not guessed.
        $this->assertTrue($byKey['result.revenue']->isMissing());
        $this->assertTrue($byKey['laytime.state']->isMissing());
        $this->assertStringContainsString('(not recorded)', $byKey['laytime.state']->line());
        $this->assertNotSame([], $pack->missing());

        // Ids are stable and citable; the fingerprint follows the figures.
        $this->assertSame('F1', $pack->facts[0]->id);
        $this->assertSame($pack->fingerprint(), $this->pack()->fingerprint(), 'The same figures fingerprint the same.');
        $this->assertSame(['F4', 'F7'], $pack->citedIn('Cargo is coal [F4] and progress is slow [F7], unlike [F999].'));
    }

    #[Test]
    public function the_facts_are_shown_and_the_screen_works_with_ai_switched_off(): void
    {
        config(['cargoflow.ai.enabled' => false]);
        $this->app->instance(AiProvider::class, new NullAiProvider);

        $this->actingAs($this->operator)->get("/operations/{$this->operation->ulid}/explanation")->assertOk()
            ->assertSee('data-fact="quantity.delivered"', false)
            ->assertSee('61.000 t')
            ->assertSee(__('ai.explain.disabled'))
            ->assertSee('data-ai-off', false)
            ->assertSee(__('ai.explain.not_recorded'))
            ->assertDontSee('data-explanation', false)
            ->assertDontSee('data-explain', false);

        $this->actingAs($this->operator)->from("/operations/{$this->operation->ulid}/explanation")
            ->post("/operations/{$this->operation->ulid}/explanation")
            ->assertSessionHasErrors(['ai' => __('ai.errors.disabled')]);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, AiInterpretation::query()->count()));
    }

    #[Test]
    public function a_reading_is_written_from_the_facts_cites_them_and_is_reused_for_the_same_figures(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith(
            "Discharge is 6.1 % complete [F7] with 939.000 t still to come [F8].\nNo laytime calculation exists [F17], so demurrage exposure is unknown.");
        $this->enable($provider);

        $this->actingAs($this->operator)->from("/operations/{$this->operation->ulid}/explanation")
            ->post("/operations/{$this->operation->ulid}/explanation")->assertSessionHas('status', __('ai.explain.flash'));

        $stored = $this->tenant()->runForCompany($this->atlas, fn () => AiInterpretation::query()->with('interaction')->sole());
        $this->assertSame([ExplainOperation::PROMPT_VERSION, 'en', $this->pack()->fingerprint()], [
            $stored->prompt_version, $stored->locale, $stored->fact_fingerprint,
        ]);
        $this->assertSame(['F7', 'F8', 'F17'], $stored->citedIds());
        $this->assertStringContainsString('939.000 t', $stored->facts, 'The facts it was given are kept with the answer.');
        $this->assertSame($this->operator->id, $stored->created_by_user_id);

        // The prompt carries the facts and the rules, and nothing else about the tenant.
        $this->assertCount(1, $provider->prompts);
        $this->assertStringContainsString('[F1] Operation: OP-AI', $provider->prompts[0]->user);
        $this->assertStringContainsString('Cite every claim with the fact id', $provider->prompts[0]->system);
        $this->assertStringContainsString('(not recorded)', $provider->prompts[0]->user);

        // Asking again for the same figures reuses the stored answer; refreshing asks once more.
        $this->actingAs($this->operator)->get("/operations/{$this->operation->ulid}/explanation")->assertOk()
            ->assertSee('data-explanation', false)
            ->assertSee('939.000 t')
            ->assertSee(__('ai.explain.again'));
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(
            $this->pack()->fingerprint(),
            app(ExplainOperation::class)->explain($this->operator, $this->operation, 'en')->fact_fingerprint,
        ));
        $this->assertCount(1, $provider->prompts, 'The same facts cost nothing to explain again.');

        $provider->answerWith('Still 6.1 % complete [F7].');
        $this->actingAs($this->operator)->from("/operations/{$this->operation->ulid}/explanation")
            ->post("/operations/{$this->operation->ulid}/explanation", ['refresh' => '1'])->assertSessionHas('status');
        $this->assertCount(2, $provider->prompts);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(1, AiInterpretation::query()->count(), 'The same facts keep one answer.'));
    }

    #[Test]
    public function a_changed_figure_makes_the_reading_stale_and_an_uncited_answer_is_refused(): void
    {
        $provider = (new FakeAiProvider)->answerWith('Discharge is 6.1 % complete [F7].');
        $this->enable($provider);
        $before = $this->pack()->fingerprint();

        $this->actingAs($this->operator)->from("/operations/{$this->operation->ulid}/explanation")
            ->post("/operations/{$this->operation->ulid}/explanation")->assertSessionHas('status');

        // One more trip: the figures move, so the stored reading no longer applies to them.
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $carrier = Counterparty::query()->where('name', 'Anadolu Lojistik')->sole();
            app(RecordTruckLoad::class)($this->operator, $this->operation, new TruckLoadData(
                '31 AL 3', WeighbridgeReading::from(null, null, '32', UnitOfMeasure::MetricTonne),
                CarbonImmutable::parse('2026-09-16 09:00', 'UTC'), carrier: $carrier));
        });

        $this->assertNotSame($before, $this->pack()->fingerprint());
        $this->actingAs($this->operator)->get("/operations/{$this->operation->ulid}/explanation")->assertOk()
            ->assertDontSee('data-explanation', false)
            ->assertSee('93.000 t')
            ->assertSee(__('ai.explain.ask'));

        // An answer that cites nothing cannot be traced to a record, so it is not kept.
        $provider->answerWith('Everything looks broadly fine and the vessel will probably finish soon.');
        $this->actingAs($this->operator)->from("/operations/{$this->operation->ulid}/explanation")
            ->post("/operations/{$this->operation->ulid}/explanation")
            ->assertSessionHasErrors(['ai' => __('ai.errors.uncited')]);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(1, AiInterpretation::query()->count()));

        // The call that produced it is still metered: it cost money even though it was rejected.
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(2, AiInteraction::query()->count()));
    }

    #[Test]
    public function explaining_needs_the_ai_permission_and_stays_inside_the_tenant(): void
    {
        $provider = (new FakeAiProvider)->answerWith('Fine [F1].');
        $this->enable($provider);

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/operations/{$this->operation->ulid}/explanation")->assertForbidden();
        $this->actingAs($field)->post("/operations/{$this->operation->ulid}/explanation")->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/explanation")->assertNotFound();
        $this->assertCount(0, $provider->prompts);
    }
}
