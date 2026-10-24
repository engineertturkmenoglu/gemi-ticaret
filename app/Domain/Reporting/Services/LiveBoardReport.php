<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\AttentionReason;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationAttention;
use App\Domain\Operation\Services\OperationLifecycle;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Operation\ValueObjects\OperationProgress;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\SofEvent;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything moving right now, on one screen: each ship under way with her contracts, her lifecycle, how far
 * her discharge has come, what the statement of facts last recorded, where she was last seen and what is wrong
 * — then the ships still to come and the ones that just finished. Every figure is read through the service
 * that owns it (progress, attention, lifecycle), so this board can never disagree with the operation screen.
 */
final readonly class LiveBoardReport
{
    /** Operations under way read in full; beyond this the board says it is showing the first ones. */
    private const int ACTIVE_LIMIT = 20;

    private const int UPCOMING_LIMIT = 12;

    private const int RECENT_DAYS = 30;

    private const array UNDER_WAY = [OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging];

    private const array UPCOMING = [OperationStatus::Draft, OperationStatus::Planned, OperationStatus::Nominated];

    public function __construct(
        private OperationProgressReport $progress,
        private OperationAttention $attention,
        private OperationLifecycle $lifecycle,
    ) {}

    /**
     * @return array{
     *     active: list<array{operation: Operation, progress: OperationProgress, lifecycle: array<string, mixed>, events: Collection<int, SofEvent>, positions: array<string, VesselPositionReport>, reasons: list<AttentionReason>}>,
     *     activeCapped: bool,
     *     upcoming: list<array{operation: Operation, reasons: list<AttentionReason>, etaDays: int|null}>,
     *     recent: list<array{operation: Operation, completedAt: CarbonImmutable|null}>,
     *     fleet: list<array{name: string, lat: float, lon: float, url: string, status: string, reference: string, kind: string, age: string}>,
     *     totals: array{underWay: int, upcoming: int, cargo: Quantity, discharged: Quantity, last24: Quantity, inTransit: int, vehicles: int, exceptions: int, behind: int}
     * }
     */
    public function build(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $with = [
            'vessel:id,ulid,name,imo_number,flag_country_code,vessel_type', 'operationVessels.vessel:id,ulid,name',
            'commodity', 'loadPort:id,name,unlocode,timezone', 'dischargePort:id,name,unlocode,timezone',
            'contracts' => fn ($q) => $q->with('counterparty:id,name')->orderBy('contracts.id'),
            'statusChanges' => fn ($q) => $q->orderByDesc('changed_at'),
        ];

        $underWay = Operation::query()->whereIn('status', self::UNDER_WAY)->with($with)
            ->orderBy('eta_sort')->orderByDesc('id')->limit(self::ACTIVE_LIMIT + 1)->get();
        $capped = $underWay->count() > self::ACTIVE_LIMIT;
        $underWay = $underWay->take(self::ACTIVE_LIMIT);

        // The last few things the statement of facts recorded, for every ship under way at once.
        /** @var Collection<int, Collection<int, SofEvent>> $events */
        $events = SofEvent::query()->whereIn('operation_id', $underWay->modelKeys())->with('type')
            ->orderByDesc('occurred_at')->get()->groupBy('operation_id')->map(fn (Collection $rows) => $rows->take(4)->values());

        $coming = Operation::query()->whereIn('status', self::UPCOMING)->with($with)->orderBy('eta_sort')->orderByDesc('id')->limit(self::UPCOMING_LIMIT)->get();

        // The last sighting of every ship on these operations — under way and coming — read in one pass.
        $vesselIds = $underWay->concat($coming)->flatMap(fn (Operation $o) => $this->vesselsOf($o)->pluck('id'))->unique()->values()->all();
        $sightings = $vesselIds === [] ? collect() : VesselPositionReport::query()->whereIn('vessel_id', $vesselIds)
            ->orderByDesc('reported_at')->orderByDesc('id')->get()->unique('vessel_id')->keyBy('vessel_id');

        $active = [];
        $fleet = [];
        $cargo = Quantity::zero(Dimension::Mass);
        $discharged = Quantity::zero(Dimension::Mass);
        $last24 = Quantity::zero(Dimension::Mass);
        $inTransit = $vehicles = $exceptions = $behind = 0;

        foreach ($underWay as $operation) {
            $progress = $this->progress->for($operation, $now);
            $positions = [];
            foreach ($this->vesselsOf($operation) as $vessel) {
                $sighting = $sightings->get($vessel->id);
                if ($sighting instanceof VesselPositionReport) {
                    $positions[$vessel->ulid] = $sighting;
                    $fleet[] = $this->marker($vessel, $sighting, $operation, 'under_way');
                }
            }

            if ($progress->reference !== null && $progress->reference->dimension === Dimension::Mass) {
                $cargo = $cargo->plus($progress->reference);
            }
            $discharged = $discharged->plus($progress->discharged);
            $last24 = $last24->plus($progress->last24Hours);
            $inTransit += $progress->inTransit;
            $vehicles += $progress->activeVehicles24Hours;
            $exceptions += $progress->exceptionCount();
            $behind += $progress->isBehindRequiredRate() ? 1 : 0;

            $active[] = [
                'operation' => $operation,
                'progress' => $progress,
                'lifecycle' => $this->lifecycle->for($operation),
                'events' => $events->get($operation->id) ?? new Collection,
                'positions' => $positions,
                'reasons' => $this->attention->reasons($operation, $now),
            ];
        }

        $upcoming = [];
        foreach ($coming as $operation) {
            // Ships still on their way (or loading) are on the map too, in their own colour.
            foreach ($this->vesselsOf($operation) as $vessel) {
                $sighting = $sightings->get($vessel->id);
                if ($sighting instanceof VesselPositionReport) {
                    $fleet[] = $this->marker($vessel, $sighting, $operation, 'coming');
                }
            }
            $upcoming[] = [
                'operation' => $operation,
                'reasons' => $this->attention->reasons($operation, $now),
                'etaDays' => $operation->eta_discharge !== null ? (int) floor($now->diffInDays($operation->eta_discharge, false)) : null,
            ];
        }

        // Finished in the last month: when each one reached "completed", from its own history.
        $recent = [];
        foreach (Operation::query()->whereIn('status', [OperationStatus::Completed, OperationStatus::Reconciled])
            ->where('status_changed_at', '>=', $now->subDays(self::RECENT_DAYS))->with($with)->orderByDesc('status_changed_at')->limit(8)->get() as $operation) {
            $completed = $operation->statusChanges->first(fn (OperationStatusChange $change) => $change->to_status === OperationStatus::Completed);
            $recent[] = ['operation' => $operation, 'completedAt' => $completed?->changed_at];
        }

        return [
            'active' => $active,
            'activeCapped' => $capped,
            'upcoming' => $upcoming,
            'recent' => $recent,
            'fleet' => $fleet,
            'totals' => [
                'underWay' => count($active), 'upcoming' => count($upcoming),
                'cargo' => $cargo, 'discharged' => $discharged, 'last24' => $last24,
                'inTransit' => $inTransit, 'vehicles' => $vehicles, 'exceptions' => $exceptions, 'behind' => $behind,
            ],
        ];
    }

    /**
     * The ships of an operation: its parcels when it has them, otherwise the one vessel it names.
     *
     * @return Collection<int, Vessel>
     */
    private function vesselsOf(Operation $operation): Collection
    {
        $parcels = $operation->operationVessels->map(fn ($parcel) => $parcel->vessel)->filter()->values();
        if ($parcels->isNotEmpty()) {
            return $parcels;
        }

        return $operation->vessel !== null ? new Collection([$operation->vessel]) : new Collection;
    }

    /**
     * @return array{name: string, lat: float, lon: float, url: string, status: string, reference: string, kind: string, age: string}
     */
    private function marker(Vessel $vessel, VesselPositionReport $sighting, Operation $operation, string $kind): array
    {
        return [
            'name' => $vessel->name, 'lat' => (float) $sighting->latitude, 'lon' => (float) $sighting->longitude,
            'url' => route('operations.show', $operation), 'status' => $operation->status->label(), 'reference' => $operation->reference,
            'kind' => $kind, 'age' => $sighting->reported_at->diffForHumans(),
        ];
    }
}
