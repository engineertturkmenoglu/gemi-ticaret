<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Operation;

/**
 * Drill-down for bulk weight reconciliation: delivered legs ranked by absolute destination − port variance,
 * with their tolerance verdict.
 */
final readonly class LegVarianceReport
{
    public function __construct(
        private BulkWeightInputsLoader $loader,
        private ToleranceCalculator $tolerances,
    ) {}

    /**
     * @return list<array{leg: LegInput, variance: Quantity, within: bool|null, allowed_shortage: Quantity|null}>
     */
    public function worst(Operation $operation, int $limit = 20): array
    {
        $inputs = $this->loader->load($operation);
        $rows = [];

        foreach ($inputs->legs as $leg) {
            if ($leg->destinationNet === null) {
                continue;
            }
            $variance = $leg->destinationNet->minus($leg->portNet);
            $evaluation = $inputs->legTolerance !== null ? $this->tolerances->evaluate($inputs->legTolerance, $leg->portNet, $variance) : null;
            $rows[] = ['leg' => $leg, 'variance' => $variance, 'within' => $evaluation?->withinTolerance, 'allowed_shortage' => $evaluation?->allowedShortage];
        }

        // Largest absolute difference first: gains are as suspicious as losses.
        usort($rows, fn (array $a, array $b) => $b['variance']->base->abs()->compareTo($a['variance']->base->abs()));

        return array_slice($rows, 0, $limit);
    }
}
