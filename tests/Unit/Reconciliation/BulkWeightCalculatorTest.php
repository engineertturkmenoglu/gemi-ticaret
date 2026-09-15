<?php

declare(strict_types=1);

namespace Tests\Unit\Reconciliation;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Services\MoistureNormalizer;
use App\Domain\Reconciliation\Strategies\BulkWeight\BulkWeightCalculator;
use App\Domain\Reconciliation\Strategies\BulkWeight\BulkWeightInputs;
use App\Domain\Reconciliation\Strategies\BulkWeight\EvidenceSource;
use App\Domain\Reconciliation\Strategies\BulkWeight\FigureInput;
use App\Domain\Reconciliation\Strategies\BulkWeight\LegInput;
use App\Domain\Reconciliation\Strategies\BulkWeight\UnitPrice;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Models\ToleranceProfile;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Expected figures computed independently with bc (scale 12), percentages rounded half-up to 4 dp.
 */
final class BulkWeightCalculatorTest extends TestCase
{
    private function calculator(): BulkWeightCalculator
    {
        return new BulkWeightCalculator(new ToleranceCalculator, new MoistureNormalizer);
    }

    private function profile(ToleranceScope $scope, string $expectedLoss, string $tolerance, ?string $minimum = null): ToleranceProfile
    {
        return (new ToleranceProfile)->forceFill([
            'ulid' => strtolower((string) Str::ulid()), 'scope' => $scope, 'expected_loss_pct' => $expectedLoss,
            'tolerance_pct' => $tolerance, 'minimum_tolerance_base' => $minimum,
        ]);
    }

    private function t(string $tonnes): Quantity
    {
        return Quantity::of($tonnes, UnitOfMeasure::MetricTonne);
    }

    private function kg(string $kg): Quantity
    {
        return Quantity::of($kg, UnitOfMeasure::Kilogram);
    }

    private function leg(int $sequence, string $port, ?string $destination): LegInput
    {
        return new LegInput(new EvidenceReference('transport_leg', 'leg'.$sequence), $sequence, '31AL'.$sequence, $this->kg($port), DataConfidence::Confirmed,
            $destination !== null ? $this->kg($destination) : null, $destination !== null ? DataConfidence::Confirmed : null);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function inputs(array $overrides = []): BulkWeightInputs
    {
        $values = array_merge([
            'moistureGoverned' => true,
            'dischargeComplete' => false,
            'billOfLading' => new FigureInput($this->t('18500'), DataConfidence::Confirmed, '9.10', [new EvidenceReference('measurement_event', 'bl')]),
            'loadSurvey' => new FigureInput($this->t('18526.4'), DataConfidence::Surveyor, '9.10'),
            'dischargeSurvey' => new FigureInput($this->t('18410.2'), DataConfidence::Surveyor, '9.35', [new EvidenceReference('measurement_event', 'dds')]),
            'shipFigureLoad' => null,
            'shipFigureDischarge' => null,
            'legs' => [$this->leg(1, '32140', '32050'), $this->leg(2, '31000', '30000'), $this->leg(3, '30500', null)],
            'operationTolerance' => $this->profile(ToleranceScope::Operation, '0.10', '0.20'),
            'legTolerance' => $this->profile(ToleranceScope::Leg, '0.10', '0.30', '20'),
            'unitPrice' => new UnitPrice(Money::of('118.50', 'USD'), UnitOfMeasure::MetricTonne, new EvidenceSource('contract', 'c1', 'PC-1')),
            'notes' => [],
        ], $overrides);

        return new BulkWeightInputs(...$values);
    }

    #[Test]
    public function the_final_headline_is_the_dry_outturn_against_the_bill_of_lading(): void
    {
        $result = $this->calculator()->calculate($this->inputs());

        $this->assertSame(ReconciliationStage::Final, $result->stage);
        $this->assertSame('16816500.000', $result->reference->toStorage());
        $this->assertSame('-127653.700', $result->varianceAbs->toStorage());
        $this->assertSame('-0.7591', $result->variancePct->toString());
        $this->assertFalse($result->withinTolerance);
        // (127,653.7 − 16,816.5 expected loss) kg = 110.8372 t × 118.50 USD
        $this->assertSame('13134.2082', $result->financialExposure?->toStorage());
        $this->assertSame(DataConfidence::Surveyor, $result->confidence);
        $this->assertSame(['bill_of_lading', 'discharge_draft_survey'], array_map(fn ($l) => $l->key, $result->breakdown));
        $this->assertEqualsCanonicalizing(['measurement_event:bl', 'measurement_event:dds'], array_map(fn ($e) => $e->type.':'.$e->ulid, $result->evidence()));

        $this->assertSame('outturn_vs_bl', $result->headlineKey);
        $headline = $result->headline();
        $this->assertSame('dry', $headline?->basis);
        $this->assertSame('50449.500', $headline?->tolerance?->allowedShortage->toStorage());

        $loading = $result->comparison('load_survey_vs_bl');
        $this->assertSame('23997.600', $loading?->variance->toStorage());
        $this->assertSame('0.1427', $loading?->variancePct->toString());
        $this->assertTrue($loading?->withinTolerance);

        $voyage = $result->comparison('discharge_survey_vs_load_survey');
        $this->assertSame('-151651.300', $voyage?->variance->toStorage());
        $this->assertSame('-0.9005', $voyage?->variancePct->toString());

        $shore = $result->comparison('weighbridge_vs_discharge_survey');
        $this->assertSame('93640.000', $shore?->observed->toStorage());
        $this->assertSame('-99.4914', $shore?->variancePct->toString());
        $this->assertNull($shore?->withinTolerance, 'No verdict while discharge is in progress.');

        $land = $result->comparison('destination_vs_weighbridge');
        $this->assertSame('-1090.000', $land?->variance->toStorage());
        $this->assertSame('-1.7263', $land?->variancePct->toString());
        $this->assertSame(['delivered_legs' => 2, 'legs' => 3, 'legs_out_of_tolerance' => 1], $land?->meta);

        $this->assertSame(['discharge_in_progress'], $result->notes);
        $this->assertSame(64, strlen((string) $result->inputHash));
    }

    #[Test]
    public function without_an_outturn_the_provisional_headline_is_the_road_variance_of_delivered_trips(): void
    {
        $result = $this->calculator()->calculate($this->inputs(['dischargeSurvey' => null]));

        $this->assertSame(ReconciliationStage::Provisional, $result->stage);
        $this->assertSame('63140.000', $result->reference->toStorage());
        $this->assertSame('-1090.000', $result->varianceAbs->toStorage());
        $this->assertFalse($result->withinTolerance);
        // (1,090 − 63.14) kg × 118.50 USD/t
        $this->assertSame('121.6829', $result->financialExposure?->toStorage());
        $this->assertSame(['port_weighbridge_delivered', 'destination_weighbridge_delivered'], array_map(fn ($l) => $l->key, $result->breakdown));
        $this->assertNull($result->comparison('outturn_vs_bl'));
        $this->assertSame('destination_vs_weighbridge', $result->headline()?->key);
    }

    #[Test]
    public function a_completed_discharge_without_survey_uses_the_weighbridge_total_as_outturn_on_a_wet_basis(): void
    {
        $result = $this->calculator()->calculate($this->inputs([
            'moistureGoverned' => false, 'dischargeComplete' => true, 'loadSurvey' => null, 'dischargeSurvey' => null,
            'billOfLading' => new FigureInput($this->t('94'), DataConfidence::Confirmed),
        ]));

        $this->assertSame(ReconciliationStage::Final, $result->stage);
        $this->assertSame('-360.000', $result->varianceAbs->toStorage());
        $this->assertSame('-0.3830', $result->variancePct->toString());
        $this->assertFalse($result->withinTolerance);
        $this->assertSame('31.5210', $result->financialExposure?->toStorage());
        $this->assertSame('wet', $result->comparison('outturn_vs_bl')?->basis);
        $this->assertSame(['outturn_from_weighbridge'], $result->notes);
    }

    #[Test]
    public function shortages_inside_expected_loss_carry_no_exposure_and_missing_inputs_are_explained(): void
    {
        $small = $this->calculator()->calculate($this->inputs(['dischargeSurvey' => new FigureInput($this->t('18490'), DataConfidence::Surveyor, '9.10')]));
        $this->assertTrue($small->withinTolerance);
        $this->assertTrue(Money::zero('USD')->equals($small->financialExposure ?? Money::of('1', 'USD')));

        $wet = $this->calculator()->calculate($this->inputs(['dischargeSurvey' => new FigureInput($this->t('18410.2'), DataConfidence::Disputed)]));
        $this->assertSame('wet', $wet->comparison('outturn_vs_bl')?->basis);
        $this->assertContains('moisture_missing_wet_basis', $wet->notes);
        $this->assertSame(DataConfidence::Disputed, $wet->confidence);

        $bare = $this->calculator()->calculate($this->inputs(['operationTolerance' => null, 'unitPrice' => null]));
        $this->assertNull($bare->withinTolerance);
        $this->assertNull($bare->financialExposure);
        $this->assertContains('no_tolerance_profile', $bare->notes);
        $this->assertContains('no_contract_price', $bare->notes);

        try {
            $this->calculator()->calculate($this->inputs(['billOfLading' => null, 'dischargeSurvey' => null, 'legs' => []]));
            $this->fail('Expected ReconciliationNotPossible.');
        } catch (ReconciliationNotPossible $e) {
            $this->assertSame(['bill_of_lading', 'outturn', 'delivered_trips'], $e->missing);
        }
    }

    #[Test]
    public function the_input_hash_changes_with_any_figure_and_the_calculation_is_deterministic(): void
    {
        $inputs = $this->inputs();
        $a = $this->calculator()->calculate($inputs);
        $b = $this->calculator()->calculate($inputs);
        $this->assertSame($a->fingerprint(), $b->fingerprint());

        $changed = $this->inputs(['legs' => [$this->leg(1, '32140', '32051'), $this->leg(2, '31000', '30000'), $this->leg(3, '30500', null)]]);
        $this->assertNotSame($inputs->hash(BulkWeightCalculator::VERSION), $changed->hash(BulkWeightCalculator::VERSION));
    }
}
