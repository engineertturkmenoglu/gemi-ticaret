<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Services;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Strategies\BulkWeight\FigureInput;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\OperationVessel;
use Illuminate\Support\Collection;

/**
 * Current vessel figures of an operation and the choice between several of one kind: the strongest
 * confidence first, then the latest. Shared by reconciliation input loaders.
 *
 * When an operation carries more than one vessel, a kind is not a choice but a sum: each ship has
 * her own bill of lading, and the operation's figure is all of them added up.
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
     * The current figures of one vessel on the operation.
     *
     * @return Collection<int, MeasurementEvent>
     */
    public function currentFor(OperationVessel $parcel): Collection
    {
        return $parcel->figures()->whereNull('superseded_at')->whereNotNull('port_side')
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

        $note = function (string $key) use (&$notes): void {
            if (! in_array($key, $notes, true)) {
                $notes[] = $key;
            }
        };

        /** @var Collection<int, Collection<int, MeasurementEvent>> $perVessel */
        $perVessel = $matching->groupBy(fn (MeasurementEvent $m): int => (int) $m->operation_vessel_id);

        $chosen = $perVessel->map(function (Collection $group) use ($kind, $note): MeasurementEvent {
            if ($group->count() > 1) {
                $note('several_figures_'.$kind->value);
            }

            /** @var MeasurementEvent $best */
            $best = $group->sortBy([
                fn (MeasurementEvent $a, MeasurementEvent $b) => $a->confidence->rank() <=> $b->confidence->rank(),
                fn (MeasurementEvent $a, MeasurementEvent $b) => $b->measured_at->getTimestamp() <=> $a->measured_at->getTimestamp(),
            ])->first();

            return $best;
        })->values();

        if ($chosen->count() > 1) {
            $note('figures_per_vessel');
        }

        return $this->combine($chosen, $note);
    }

    /**
     * One figure per vessel becomes one figure for the operation: quantities added, confidence as
     * weak as the weakest of them, every measurement kept as evidence.
     *
     * @param  Collection<int, MeasurementEvent>  $chosen
     * @param  callable(string): void  $note
     */
    private function combine(Collection $chosen, callable $note): FigureInput
    {
        /** @var MeasurementEvent $first */
        $first = $chosen->first();

        $quantity = $chosen->skip(1)->reduce(
            fn (Quantity $carry, MeasurementEvent $m): Quantity => $carry->plus($m->quantity()),
            $first->quantity(),
        );

        $damaged = null;
        foreach ($chosen as $measurement) {
            if ($measurement->damaged_base === null) {
                continue;
            }
            $part = Quantity::fromStorage($measurement->damaged_base, $measurement->dimension);
            $damaged = $damaged === null ? $part : $damaged->plus($part);
        }

        // Moisture is a property of a cargo, not a sum: two ships with different moisture have no
        // single figure, and saying so beats inventing an average nobody measured.
        $moistures = $chosen->pluck('moisture_pct')->unique();
        $moisture = $moistures->count() === 1 ? $first->moisture_pct : null;
        if ($moistures->count() > 1) {
            $note('moisture_not_summed');
        }

        return new FigureInput(
            $quantity,
            DataConfidence::weakest($chosen->map(fn (MeasurementEvent $m) => $m->confidence)->all()),
            $moisture,
            array_values($chosen->map(fn (MeasurementEvent $m) => new EvidenceReference('measurement_event', $m->ulid))->all()),
            $damaged,
        );
    }
}
