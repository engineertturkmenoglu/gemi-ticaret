<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Services;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Strategies\BulkWeight\FigureInput;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use Illuminate\Support\Collection;

/**
 * Current vessel figures of an operation and the choice between several of one kind: the strongest
 * confidence first, then the latest. Shared by reconciliation input loaders.
 */
final class VesselFigureSelector
{
    /**
     * @return Collection<int, MeasurementEvent>
     */
    public function current(Operation $operation): Collection
    {
        return $operation->measurements()->whereNull('transport_leg_id')->whereNull('superseded_at')
            ->whereNotNull('port_side')
            ->orderBy('measured_at')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, MeasurementEvent>  $figures
     * @param  list<string>  $notes
     */
    public function pick(Collection $figures, VesselFigureKind $kind, Dimension $dimension, array &$notes): ?FigureInput
    {
        $matching = $figures->filter(fn (MeasurementEvent $m) => $m->dimension === $dimension
            && VesselFigureKind::fromMeasurement($m->point, $m->method, $m->port_side) === $kind)->values();
        if ($matching->isEmpty()) {
            return null;
        }
        if ($matching->count() > 1) {
            $notes[] = 'several_figures_'.$kind->value;
        }

        /** @var MeasurementEvent $chosen */
        $chosen = $matching->sortBy([
            fn (MeasurementEvent $a, MeasurementEvent $b) => $a->confidence->rank() <=> $b->confidence->rank(),
            fn (MeasurementEvent $a, MeasurementEvent $b) => $b->measured_at->getTimestamp() <=> $a->measured_at->getTimestamp(),
        ])->first();

        return new FigureInput(
            $chosen->quantity(),
            $chosen->confidence,
            $chosen->moisture_pct,
            [new EvidenceReference('measurement_event', $chosen->ulid)],
            $chosen->damaged_base !== null ? Quantity::fromStorage($chosen->damaged_base, $chosen->dimension) : null,
        );
    }
}
