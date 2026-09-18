<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Providers\FakeAiProvider;
use App\Domain\Intelligence\Providers\NullAiProvider;
use App\Domain\Intelligence\Services\PortfolioFactPack;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reporting\Services\PortfolioReport;
use App\Domain\Reporting\ValueObjects\PortfolioSummary;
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
 * The executive view rolls up what the operation screens already say, and an optional reading cites those
 * figures. With AI off it is still a full portfolio summary.
 */
final class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $executive;

    private Operation $aurora;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'Europe/Istanbul']);
        $this->executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->aurora = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun, $owner): Operation {
            $make = function (string $reference, OperationStatus $status) use ($coal, $taranto, $iskenderun): Operation {
                $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
                $operation->forceFill(['reference' => $reference, 'status' => $status, 'status_changed_at' => now()])->save();

                return $operation;
            };

            $aurora = $make('OP-EXEC-1', OperationStatus::Discharging);
            $make('OP-EXEC-2', OperationStatus::Planned);

            app(RecordVesselFigure::class)($owner, $aurora, new VesselFigureData(
                VesselFigureKind::BillOfLading, '18500', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-10 08:00', 'UTC'), DataConfidence::Confirmed));

            $carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $carrier->id, 'type' => CounterpartyType::Carrier])->save();
            app(RecordTruckLoad::class)($owner, $aurora, new TruckLoadData(
                '31 AL 1', WeighbridgeReading::from(null, null, '30', UnitOfMeasure::MetricTonne),
                CarbonImmutable::parse('2026-09-16 06:00', 'UTC'), carrier: $carrier));

            // A claim with a deadline nine days away.
            $claim = app(OpenCase::class)($owner, $aurora, new CaseData(
                type: CaseType::Demurrage, title: 'Owners demurrage', currency: 'USD',
                counterparty: $carrier, amountClaimed: '3500', direction: ClaimDirection::Receivable,
                timeBarOn: CarbonImmutable::parse('2026-09-26', 'UTC'),
            ));
            app(TransitionCase::class)($owner, $claim, CaseStatus::Submitted, 'Evidence pack follows; claim letter sent to beat the time bar.');

            return $aurora;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function summary(): PortfolioSummary
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(PortfolioReport::class)->summary());
    }

    private function fingerprint(): string
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(PortfolioFactPack::class)->for(app(PortfolioReport::class)->summary())->fingerprint());
    }

    private function formatted(?Quantity $quantity): ?string
    {
        return $quantity === null ? null : $this->tenant()->runForCompany($this->atlas, fn () => app(QuantityFormatter::class)->format($quantity));
    }

    #[Test]
    public function the_roll_up_counts_what_the_operation_screens_say(): void
    {
        $summary = $this->summary();

        $this->assertSame(1, $summary->activeOperations, 'Only the discharging operation is under way.');
        $this->assertSame(['discharging' => 1, 'planned' => 1], $summary->operationsByStatus);
        $this->assertSame('18,500.000 t', $this->formatted($summary->cargoInProgress));
        $this->assertSame('30.000 t', $this->formatted($summary->deliveredThisWeek));
        $this->assertSame(1, $summary->openClaims);
        $this->assertSame('3500.0000', $summary->claimedReceivable->toStorage());
        $this->assertSame('0.0000', $summary->claimedPayable->toStorage());
        $this->assertSame(1, $summary->claimsAtRisk(), 'Nine days is inside the fortnight.');
        $this->assertSame(9, $summary->timeBars[0]['days']);
        $this->assertSame('USD', $summary->currency);
        $this->assertSame([], $summary->onDemurrage, 'No laytime calculation has been saved.');
    }

    #[Test]
    public function the_facts_are_shown_and_the_page_works_with_ai_off(): void
    {
        config(['cargoflow.ai.enabled' => false]);
        $this->app->instance(AiProvider::class, new NullAiProvider);

        $this->actingAs($this->executive)->get('/executive')->assertOk()
            ->assertSee('data-kpi-active', false)
            ->assertSee('data-fact="claims.next_time_bar"', false)
            ->assertSee('2026-09-26')
            ->assertSee('18,500.000 t')
            ->assertSee('data-ai-off', false)
            ->assertDontSee('data-explanation', false)
            ->assertDontSee('data-explain', false)
            ->assertDontSee('reporting.executive.', false);

        $this->actingAs($this->executive)->from('/executive')->post('/executive/reading')
            ->assertSessionHasErrors(['ai' => __('ai.errors.disabled')]);
    }

    #[Test]
    public function a_reading_cites_the_portfolio_facts_and_is_reused_until_a_figure_moves(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith(
            'One claim is nine days from its time bar [F12] and one operation is still discharging [F2]. Nothing is on demurrage [F14].');
        config(['cargoflow.ai.enabled' => true, 'cargoflow.ai.monthly_budget_usd' => '50']);
        $this->app->instance(AiProvider::class, $provider);

        $this->actingAs($this->executive)->from('/executive')->post('/executive/reading')
            ->assertSessionHas('status', __('ai.explain.flash'));

        $stored = $this->tenant()->runForCompany($this->atlas, fn () => AiInterpretation::query()->sole());
        $this->assertSame([AiPurpose::ExecutiveReading, null, $this->executive->id], [$stored->purpose, $stored->operation_id, $stored->created_by_user_id]);
        $this->assertSame(['F12', 'F2', 'F14'], $stored->citedIds());
        $this->assertStringContainsString('Portfolio facts:', $provider->prompts[0]->user);
        $this->assertStringContainsString('Cite every claim', $provider->prompts[0]->system);

        $this->actingAs($this->executive)->get('/executive')->assertOk()->assertSee('data-explanation', false);

        // Asking again with the same figures costs nothing.
        $this->actingAs($this->executive)->from('/executive')->post('/executive/reading')->assertSessionHas('status');
        $this->assertCount(1, $provider->prompts);

        // A new trip moves a figure, so the stored reading no longer applies.
        $before = $this->fingerprint();
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $carrier = Counterparty::query()->where('name', 'Anadolu Lojistik')->sole();
            app(RecordTruckLoad::class)($this->executive, $this->aurora, new TruckLoadData(
                '31 AL 2', WeighbridgeReading::from(null, null, '31', UnitOfMeasure::MetricTonne),
                CarbonImmutable::parse('2026-09-16 09:00', 'UTC'), carrier: $carrier));
        });
        $this->assertNotSame($before, $this->fingerprint());
        $this->actingAs($this->executive)->get('/executive')->assertOk()->assertDontSee('data-explanation', false);

        // An answer that cites nothing is refused.
        $provider->answerWith('Things are broadly under control and the team is doing well.');
        $this->actingAs($this->executive)->from('/executive')->post('/executive/reading')
            ->assertSessionHasErrors(['ai' => __('ai.errors.uncited')]);
    }

    #[Test]
    public function the_executive_view_needs_its_own_permission_and_stays_inside_the_tenant(): void
    {
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/executive')->assertForbidden();
        $this->actingAs($field)->post('/executive/reading')->assertForbidden();

        $rival = Company::factory()->create(['reporting_currency' => 'EUR']);
        $stranger = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($stranger)->get('/executive')->assertOk()
            ->assertSee('data-kpi-active', false)
            ->assertDontSee('OP-EXEC-1')
            ->assertDontSee('2026-09-26');
    }
}
