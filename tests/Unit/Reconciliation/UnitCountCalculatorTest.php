<?php

declare(strict_types=1);

namespace Tests\Unit\Reconciliation;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Strategies\BulkWeight\EvidenceSource;
use App\Domain\Reconciliation\Strategies\BulkWeight\FigureInput;
use App\Domain\Reconciliation\Strategies\BulkWeight\UnitPrice;
use App\Domain\Reconciliation\Strategies\UnitCount\UnitCountCalculator;
use App\Domain\Reconciliation\Strategies\UnitCount\UnitCountInputs;
use App\Models\ToleranceProfile;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 40,000 bags of urea; figures checked with bc.
 */
final class UnitCountCalculatorTest extends TestCase
{
    private function pcs(string $count): Quantity
    {
        return Quantity::of($count, UnitOfMeasure::Piece);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function inputs(array $overrides = []): UnitCountInputs
    {
        return new UnitCountInputs(...array_merge([
            'billOfLading' => new FigureInput($this->pcs('40000'), DataConfidence::Confirmed),
            'loadTally' => new FigureInput($this->pcs('40000'), DataConfidence::Surveyor, damaged: $this->pcs('0')),
            'dischargeTally' => new FigureInput($this->pcs('39862'), DataConfidence::Surveyor, damaged: $this->pcs('214')),
            'billOfLadingWeight' => new FigureInput(Quantity::of('2000', UnitOfMeasure::MetricTonne), DataConfidence::Confirmed),
            'outturnWeight' => new FigureInput(Quantity::of('1993.1', UnitOfMeasure::MetricTonne), DataConfidence::Surveyor),
            'operationTolerance' => (new ToleranceProfile)->forceFill(['ulid' => strtolower((string) Str::ulid()), 'scope' => ToleranceScope::Operation, 'expected_loss_pct' => '0.05', 'tolerance_pct' => '0.10', 'minimum_tolerance_base' => null]),
            'unitPrice' => new UnitPrice(Money::of('18.40', 'USD'), UnitOfMeasure::Piece, new EvidenceSource('contract', 'c', 'PC')),
            'notes' => [],
        ], $overrides));
    }

    private function calculator(): UnitCountCalculator
    {
        return new UnitCountCalculator(new ToleranceCalculator);
    }

    #[Test]
    public function missing_and_damaged_units_are_reconciled_against_the_bill_of_lading(): void
    {
        $result = $this->calculator()->calculate($this->inputs());

        $this->assertSame(ReconciliationStrategyKey::UnitCount, $result->strategy);
        $this->assertSame('outturn_count_vs_bl', $result->headlineKey);
        $this->assertSame('-138', $result->varianceAbs->toStorage());
        $this->assertSame('-0.3450', $result->variancePct->toString());
        // band 40, expected loss 20 → allowed shortage 60
        $this->assertFalse($result->withinTolerance);
        $this->assertSame('60', $result->headline()?->tolerance?->allowedShortage->toStorage());
        // ((138 − 20) + 214 damaged) × 18.40
        $this->assertSame('6108.8000', $result->financialExposure?->toStorage());
        $this->assertSame(['damaged' => 214], $result->headline()?->meta);

        $this->assertSame('0', $result->comparison('load_tally_vs_bl')?->variance->toStorage());
        $sound = $result->comparison('sound_outturn_vs_bl');
        $this->assertSame('-352', $sound?->variance->toStorage());
        $this->assertSame('-0.8800', $sound?->variancePct->toString());
        $weight = $result->comparison('weight_outturn_vs_bl');
        $this->assertSame('-6900.000', $weight?->variance->toStorage());
        $this->assertSame('-0.3450', $weight?->variancePct->toString());
        $this->assertSame([], $result->notes);
    }

    #[Test]
    public function small_differences_leave_only_damage_exposed_and_missing_inputs_are_named(): void
    {
        $result = $this->calculator()->calculate($this->inputs(['dischargeTally' => new FigureInput($this->pcs('39990'), DataConfidence::Surveyor, damaged: $this->pcs('214'))]));
        $this->assertTrue($result->withinTolerance);
        // 10 missing is inside the 20 expected loss: only the 214 damaged bags are valued
        $this->assertSame('3937.6000', $result->financialExposure?->toStorage());

        $unpriced = $this->calculator()->calculate($this->inputs(['unitPrice' => null, 'operationTolerance' => null, 'billOfLadingWeight' => null]));
        $this->assertNull($unpriced->financialExposure);
        $this->assertNull($unpriced->withinTolerance);
        $this->assertNull($unpriced->comparison('weight_outturn_vs_bl'));
        $this->assertSame(['no_tolerance_profile', 'no_contract_price'], $unpriced->notes);

        try {
            $this->calculator()->calculate($this->inputs(['billOfLading' => null, 'dischargeTally' => null]));
            $this->fail('Expected ReconciliationNotPossible.');
        } catch (ReconciliationNotPossible $e) {
            $this->assertSame(['bill_of_lading_count', 'discharge_tally'], $e->missing);
        }
    }
}
