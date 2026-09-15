<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Cargo\Services\ToleranceEvaluation;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Services\MoistureNormalizer;
use App\Domain\Reconciliation\ValueObjects\ReconciliationComparison as Comparison;
use App\Domain\Reconciliation\ValueObjects\ReconciliationLine;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use App\Models\ToleranceProfile;

/**
 * Bulk weight reconciliation (SPEC §3.3, §4) — a pure function of BulkWeightInputs.
 *
 * Quantity chain, each link observed − reference (negative = shortage):
 *   load survey vs BL · discharge survey vs load survey (or BL) · port weighbridge total vs discharge
 *   survey · destination vs port weighbridge on delivered legs · ship's figures vs surveys (information)
 *
 * Headline:
 *   final       outturn − BL, outturn = discharge draft survey, or the port weighbridge total once
 *               discharge is complete; operation tolerance profile
 *   provisional destination − port weighbridge over delivered legs; leg tolerance profile
 *
 * Moisture-governed cargo is compared dry when both figures carry moisture, wet otherwise (noted).
 * Exposure = (shortage − expected loss)⁺ × contract unit price.
 */
final readonly class BulkWeightCalculator
{
    public const string VERSION = 'bulk-weight@1';

    public function __construct(
        private ToleranceCalculator $tolerances,
        private MoistureNormalizer $moisture,
    ) {}

    public function calculate(BulkWeightInputs $in): ReconciliationResult
    {
        $notes = $in->notes;
        $comparisons = [];
        $bl = $in->billOfLading;
        $load = $in->loadSurvey;
        $discharge = $in->dischargeSurvey;

        if ($bl !== null && $load !== null) {
            $comparisons[] = $this->compareFigures('load_survey_vs_bl', $bl, $load, $in, $in->operationTolerance, $notes);
        }
        if ($discharge !== null && ($load ?? $bl) !== null) {
            $comparisons[] = $this->compareFigures($load !== null ? 'discharge_survey_vs_load_survey' : 'discharge_survey_vs_bl', $load ?? $bl, $discharge, $in, $in->operationTolerance, $notes);
        }

        $legs = $in->legs;
        $portTotal = $this->sum(array_map(fn (LegInput $l) => $l->portNet, $legs));
        $portConfidence = DataConfidence::weakest(array_map(fn (LegInput $l) => $l->portConfidence, $legs));
        $delivered = array_values(array_filter($legs, fn (LegInput $l) => $l->isDelivered()));

        if ($legs !== [] && $discharge !== null) {
            $comparisons[] = new Comparison('weighbridge_vs_discharge_survey', $discharge->quantity, $portTotal, Comparison::BASIS_WET,
                DataConfidence::weakest([$discharge->confidence, $portConfidence]),
                $in->dischargeComplete ? $this->evaluate($in->operationTolerance, $discharge->quantity, $portTotal) : null,
                ['legs' => count($legs)]);
        }
        if ($legs !== [] && ! $in->dischargeComplete) {
            $notes[] = 'discharge_in_progress';
        }

        $landLink = null;
        if ($delivered !== []) {
            $landLink = $this->landComparison($delivered, count($legs), $in->legTolerance);
            $comparisons[] = $landLink;
        }

        foreach ([['ship_figure_load_vs_load_survey', $load, $in->shipFigureLoad], ['ship_figure_discharge_vs_discharge_survey', $discharge, $in->shipFigureDischarge]] as [$key, $survey, $ship]) {
            if ($survey !== null && $ship !== null) {
                $comparisons[] = new Comparison($key, $survey->quantity, $ship->quantity, Comparison::BASIS_WET, DataConfidence::weakest([$survey->confidence, $ship->confidence]));
            }
        }

        $outturn = match (true) {
            $discharge !== null => $discharge,
            $in->dischargeComplete && $legs !== [] => new FigureInput($portTotal, $portConfidence),
            default => null,
        };

        if ($outturn !== null && $bl !== null) {
            $headline = $this->compareFigures('outturn_vs_bl', $bl, $outturn, $in, $in->operationTolerance, $notes);
            array_unshift($comparisons, $headline);
            if ($discharge === null) {
                $notes[] = 'outturn_from_weighbridge';
            }

            return $this->result(ReconciliationStage::Final, $headline, [
                new ReconciliationLine('bill_of_lading', $headline->reference, $bl->confidence, $bl->evidence),
                new ReconciliationLine($discharge !== null ? 'discharge_draft_survey' : 'weighbridge_total', $headline->observed, $outturn->confidence, $outturn->evidence),
            ], $comparisons, $notes, $in);
        }

        if ($landLink !== null) {
            if ($bl === null) {
                $notes[] = 'bill_of_lading_missing';
            }

            return $this->result(ReconciliationStage::Provisional, $landLink, [
                new ReconciliationLine('port_weighbridge_delivered', $landLink->reference, DataConfidence::weakest(array_map(fn (LegInput $l) => $l->portConfidence, $delivered))),
                new ReconciliationLine('destination_weighbridge_delivered', $landLink->observed, DataConfidence::weakest(array_map(fn (LegInput $l) => $l->destinationConfidence ?? DataConfidence::Missing, $delivered))),
            ], $comparisons, $notes, $in);
        }

        throw new ReconciliationNotPossible(array_values(array_filter([
            $bl === null ? 'bill_of_lading' : null,
            $outturn === null ? 'outturn' : null,
            'delivered_trips', // reaching here means no trip has been delivered
        ])));
    }

    /**
     * Per-leg verdict with the leg tolerance profile (null when no profile applies or not delivered).
     */
    public function legWithinTolerance(LegInput $leg, ?ToleranceProfile $profile): ?bool
    {
        if ($leg->destinationNet === null || $profile === null) {
            return null;
        }

        return $this->tolerances->evaluate($profile, $leg->portNet, $leg->destinationNet->minus($leg->portNet))->withinTolerance;
    }

    /**
     * @param  list<string>  $notes
     */
    private function compareFigures(string $key, FigureInput $reference, FigureInput $observed, BulkWeightInputs $in, ?ToleranceProfile $profile, array &$notes): Comparison
    {
        $dry = $in->moistureGoverned && $reference->moisturePct !== null && $observed->moisturePct !== null;
        if ($in->moistureGoverned && ! $dry) {
            $notes[] = 'moisture_missing_wet_basis';
        }

        $ref = $dry ? $this->moisture->dry($reference->quantity, (string) $reference->moisturePct) : $reference->quantity;
        $obs = $dry ? $this->moisture->dry($observed->quantity, (string) $observed->moisturePct) : $observed->quantity;

        return new Comparison($key, $ref, $obs, $dry ? Comparison::BASIS_DRY : Comparison::BASIS_WET,
            DataConfidence::weakest([$reference->confidence, $observed->confidence]),
            $this->evaluate($profile, $ref, $obs));
    }

    /**
     * @param  list<LegInput>  $delivered
     */
    private function landComparison(array $delivered, int $legCount, ?ToleranceProfile $profile): Comparison
    {
        $outOfTolerance = 0;
        foreach ($delivered as $leg) {
            if ($this->legWithinTolerance($leg, $profile) === false) {
                $outOfTolerance++;
            }
        }

        $port = $this->sum(array_map(fn (LegInput $l) => $l->portNet, $delivered));
        $destination = $this->sum(array_map(fn (LegInput $l) => $l->destinationNet ?? Quantity::zero(Dimension::Mass), $delivered));
        $confidence = DataConfidence::weakest([
            ...array_map(fn (LegInput $l) => $l->portConfidence, $delivered),
            ...array_map(fn (LegInput $l) => $l->destinationConfidence ?? DataConfidence::Missing, $delivered),
        ]);

        return new Comparison('destination_vs_weighbridge', $port, $destination, Comparison::BASIS_WET, $confidence,
            $this->evaluate($profile, $port, $destination),
            ['delivered_legs' => count($delivered), 'legs' => $legCount, 'legs_out_of_tolerance' => $profile !== null ? $outOfTolerance : '']);
    }

    private function evaluate(?ToleranceProfile $profile, Quantity $reference, Quantity $observed): ?ToleranceEvaluation
    {
        return $profile === null ? null : $this->tolerances->evaluate($profile, $reference, $observed->minus($reference));
    }

    /**
     * @param  list<Quantity>  $quantities
     */
    private function sum(array $quantities): Quantity
    {
        return array_reduce($quantities, fn (Quantity $carry, Quantity $q) => $carry->plus($q), Quantity::zero(Dimension::Mass));
    }

    /**
     * @param  list<ReconciliationLine>  $lines
     * @param  list<Comparison>  $comparisons
     * @param  list<string>  $notes
     */
    private function result(ReconciliationStage $stage, Comparison $headline, array $lines, array $comparisons, array $notes, BulkWeightInputs $in): ReconciliationResult
    {
        if ($headline->tolerance === null) {
            $notes[] = 'no_tolerance_profile';
        }
        if ($in->unitPrice === null) {
            $notes[] = 'no_contract_price';
        }

        return new ReconciliationResult(
            ReconciliationStrategyKey::BulkWeight,
            self::VERSION,
            $headline->reference,
            $headline->variance,
            $headline->withinTolerance,
            $this->exposure($headline, $in->unitPrice),
            $lines,
            $stage,
            $comparisons,
            array_values(array_unique($notes)),
            $in->hash(self::VERSION),
            $headline->key,
        );
    }

    private function exposure(Comparison $headline, ?UnitPrice $price): ?Money
    {
        if ($price === null) {
            return null;
        }

        $unexplained = $headline->variance->base->negated();
        if ($headline->tolerance !== null) {
            $unexplained = $unexplained->minus($headline->tolerance->expectedLoss->base);
        }

        return $unexplained->isPositive()
            ? $price->valueOf(Quantity::fromStorage((string) $unexplained, Dimension::Mass))
            : Money::zero($price->price->currency);
    }
}
