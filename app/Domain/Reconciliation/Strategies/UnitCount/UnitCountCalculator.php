<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\UnitCount;

use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\ValueObjects\ReconciliationComparison as Comparison;
use App\Domain\Reconciliation\ValueObjects\ReconciliationLine;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use Brick\Math\BigDecimal;

/**
 * Unit count reconciliation (SPEC §3.3) — a pure function of UnitCountInputs.
 *
 *   headline        discharge tally − BL count (pieces), operation tolerance profile
 *   load tally      load tally − BL count
 *   sound outturn   (discharge tally − damaged) − BL count (information)
 *   weight          outturn weight − BL weight (secondary, information)
 *
 * Exposure = ((missing units − expected loss)⁺ + damaged units) × contract price per piece.
 */
final readonly class UnitCountCalculator
{
    public const string VERSION = 'unit-count@1';

    public function __construct(private ToleranceCalculator $tolerances) {}

    public function calculate(UnitCountInputs $in): ReconciliationResult
    {
        $bl = $in->billOfLading;
        $outturn = $in->dischargeTally;
        if ($bl === null || $outturn === null) {
            throw new ReconciliationNotPossible(array_values(array_filter([
                $bl === null ? 'bill_of_lading_count' : null,
                $outturn === null ? 'discharge_tally' : null,
            ])));
        }

        $notes = $in->notes;
        $evaluate = fn (Quantity $reference, Quantity $observed) => $in->operationTolerance !== null
            ? $this->tolerances->evaluate($in->operationTolerance, $reference, $observed->minus($reference))
            : null;

        $damaged = $outturn->damaged ?? Quantity::zero(Dimension::Count);
        $headline = new Comparison('outturn_count_vs_bl', $bl->quantity, $outturn->quantity, Comparison::BASIS_COUNT,
            DataConfidence::weakest([$bl->confidence, $outturn->confidence]), $evaluate($bl->quantity, $outturn->quantity),
            ['damaged' => (int) $damaged->toStorage()]);

        $comparisons = [$headline];
        if ($in->loadTally !== null) {
            $comparisons[] = new Comparison('load_tally_vs_bl', $bl->quantity, $in->loadTally->quantity, Comparison::BASIS_COUNT,
                DataConfidence::weakest([$bl->confidence, $in->loadTally->confidence]), $evaluate($bl->quantity, $in->loadTally->quantity));
        }
        $comparisons[] = new Comparison('sound_outturn_vs_bl', $bl->quantity, $outturn->quantity->minus($damaged), Comparison::BASIS_COUNT,
            DataConfidence::weakest([$bl->confidence, $outturn->confidence]), null, ['damaged' => (int) $damaged->toStorage()]);

        if ($in->billOfLadingWeight !== null && $in->outturnWeight !== null) {
            $comparisons[] = new Comparison('weight_outturn_vs_bl', $in->billOfLadingWeight->quantity, $in->outturnWeight->quantity, Comparison::BASIS_WET,
                DataConfidence::weakest([$in->billOfLadingWeight->confidence, $in->outturnWeight->confidence]));
        }

        if ($headline->tolerance === null) {
            $notes[] = 'no_tolerance_profile';
        }
        if ($in->unitPrice === null) {
            $notes[] = 'no_contract_price';
        }

        return new ReconciliationResult(
            ReconciliationStrategyKey::UnitCount,
            self::VERSION,
            $headline->reference,
            $headline->variance,
            $headline->withinTolerance,
            $this->exposure($headline, $damaged, $in),
            [
                new ReconciliationLine('bill_of_lading_count', $bl->quantity, $bl->confidence, $bl->evidence),
                new ReconciliationLine('discharge_tally', $outturn->quantity, $outturn->confidence, $outturn->evidence),
            ],
            ReconciliationStage::Final,
            $comparisons,
            array_values(array_unique($notes)),
            $in->hash(self::VERSION),
            $headline->key,
        );
    }

    private function exposure(Comparison $headline, Quantity $damaged, UnitCountInputs $in): ?Money
    {
        if ($in->unitPrice === null) {
            return null;
        }

        $missing = $headline->variance->base->negated();
        if ($headline->tolerance !== null) {
            $missing = $missing->minus($headline->tolerance->expectedLoss->base);
        }
        $units = ($missing->isPositive() ? $missing : BigDecimal::zero())->plus($damaged->base);

        return $in->unitPrice->valueOf(Quantity::fromStorage((string) $units, Dimension::Count));
    }
}
