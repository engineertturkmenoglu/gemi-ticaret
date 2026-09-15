<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\UnitCount;

use App\Domain\Reconciliation\Strategies\BulkWeight\FigureInput;
use App\Domain\Reconciliation\Strategies\BulkWeight\UnitPrice;
use App\Models\ToleranceProfile;

/**
 * Inputs of unit count reconciliation: piece counts (BL, tallies with damaged units) and, when the
 * cargo is also weighed, BL and outturn weights as a secondary check.
 */
final readonly class UnitCountInputs
{
    /**
     * @param  list<string>  $notes
     */
    public function __construct(
        public ?FigureInput $billOfLading,
        public ?FigureInput $loadTally,
        public ?FigureInput $dischargeTally,
        public ?FigureInput $billOfLadingWeight,
        public ?FigureInput $outturnWeight,
        public ?ToleranceProfile $operationTolerance,
        public ?UnitPrice $unitPrice,
        public array $notes = [],
    ) {}

    public function hash(string $engineVersion): string
    {
        $figure = fn (?FigureInput $f): ?array => $f?->canonical();
        $profile = $this->operationTolerance;

        return hash('sha256', json_encode([
            'v' => $engineVersion,
            'bl' => $figure($this->billOfLading),
            'lt' => $figure($this->loadTally),
            'dt' => $figure($this->dischargeTally),
            'blw' => $figure($this->billOfLadingWeight),
            'ow' => $figure($this->outturnWeight),
            'tol' => $profile === null ? null : [$profile->ulid, $profile->tolerance_pct, $profile->expected_loss_pct, $profile->minimum_tolerance_base],
            'price' => $this->unitPrice?->canonical(),
            'notes' => $this->notes,
        ], JSON_THROW_ON_ERROR));
    }
}
