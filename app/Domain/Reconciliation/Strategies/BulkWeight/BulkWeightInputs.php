<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Models\ToleranceProfile;

/**
 * Everything the bulk weight calculation depends on, already loaded and tenant-checked. The
 * calculator is a pure function of this object; `hash()` identifies it for stored runs.
 */
final readonly class BulkWeightInputs
{
    /**
     * @param  list<LegInput>  $legs
     * @param  list<string>  $notes  loader findings (reconciliation.notes.*)
     */
    public function __construct(
        public bool $moistureGoverned,
        public bool $dischargeComplete,
        public ?FigureInput $billOfLading,
        public ?FigureInput $loadSurvey,
        public ?FigureInput $dischargeSurvey,
        public ?FigureInput $shipFigureLoad,
        public ?FigureInput $shipFigureDischarge,
        public array $legs,
        public ?ToleranceProfile $operationTolerance,
        public ?ToleranceProfile $legTolerance,
        public ?UnitPrice $unitPrice,
        public array $notes = [],
    ) {}

    public function hash(string $engineVersion): string
    {
        $profile = fn (?ToleranceProfile $p): ?array => $p === null ? null : [$p->ulid, $p->tolerance_pct, $p->expected_loss_pct, $p->minimum_tolerance_base];
        $figure = fn (?FigureInput $f): ?array => $f?->canonical();

        return hash('sha256', json_encode([
            'v' => $engineVersion,
            'governed' => $this->moistureGoverned,
            'complete' => $this->dischargeComplete,
            'bl' => $figure($this->billOfLading),
            'lds' => $figure($this->loadSurvey),
            'dds' => $figure($this->dischargeSurvey),
            'sfl' => $figure($this->shipFigureLoad),
            'sfd' => $figure($this->shipFigureDischarge),
            'legs' => array_map(fn (LegInput $l) => $l->canonical(), $this->legs),
            'op_tol' => $profile($this->operationTolerance),
            'leg_tol' => $profile($this->legTolerance),
            'price' => $this->unitPrice?->canonical(),
            'notes' => $this->notes,
        ], JSON_THROW_ON_ERROR));
    }
}
