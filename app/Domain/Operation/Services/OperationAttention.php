<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Operation\Enums\AttentionReason;
use App\Domain\Operation\Enums\OperationStatus as S;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Services\PortCallProgress;
use App\Domain\Sof\Services\StatusSuggestion;
use App\Models\Operation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Exception-first rules (SPEC §2): the list shows "3 operations require attention", not "40 are fine".
 * The per-operation evaluation and the SQL scope implement the same rules and are tested together.
 */
final readonly class OperationAttention
{
    public function __construct(
        private PortCallProgress $progress,
        private StatusSuggestion $suggestion,
    ) {}

    private const array PRE_ARRIVAL = [S::Planned, S::Nominated];

    private const array ARRIVED_OR_LATER = [S::Arrived, S::Berthed, S::Discharging, S::Completed];

    private const array NOMINATED_OR_LATER = [S::Nominated, S::Arrived, S::Berthed, S::Discharging, S::Completed];

    /**
     * @return list<AttentionReason>
     */
    public function reasons(Operation $operation, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $reasons = [];

        if (in_array($operation->status, self::PRE_ARRIVAL, true)) {
            if ($operation->eta_discharge === null) {
                $reasons[] = AttentionReason::EtaMissing;
            } elseif ($operation->eta_discharge->lessThan($now)) {
                $reasons[] = AttentionReason::EtaOverdue;
            }
        }

        if (in_array($operation->status, self::ARRIVED_OR_LATER, true) && $operation->bl_quantity_base === null) {
            $reasons[] = AttentionReason::BlQuantityMissing;
        }

        if (in_array($operation->status, self::NOMINATED_OR_LATER, true) && ($operation->supplier_id === null || $operation->buyer_id === null)) {
            $reasons[] = AttentionReason::CounterpartiesMissing;
        }

        if (array_key_exists($operation->status->value, StatusSuggestion::milestonesAhead())) {
            $discharge = $this->progress->snapshot($operation->loadMissing('sofEvents.type')->sofEvents, PortSide::Discharge, $now);
            if ($this->suggestion->isBehind($operation, $discharge)) {
                $reasons[] = AttentionReason::StatusBehindSof;
            }
        }

        return $reasons;
    }

    /**
     * @param  Builder<Operation>  $query
     * @return Builder<Operation>
     */
    public function scope(Builder $query, ?CarbonImmutable $now = null): Builder
    {
        $now ??= CarbonImmutable::now('UTC');
        $values = static fn (array $statuses): array => array_map(static fn (S $s): string => $s->value, $statuses);

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->whereIn('status', $values(self::PRE_ARRIVAL))
                ->where(fn (Builder $eta) => $eta->whereNull('eta_discharge')->orWhere('eta_discharge', '<', $now)))
            ->orWhere(fn (Builder $w) => $w->whereIn('status', $values(self::ARRIVED_OR_LATER))->whereNull('bl_quantity_base'))
            ->orWhere(fn (Builder $w) => $w->whereIn('status', $values(self::NOMINATED_OR_LATER))
                ->where(fn (Builder $cp) => $cp->whereNull('supplier_id')->orWhereNull('buyer_id')))
            ->orWhere(function (Builder $w) use ($now): void {
                // Same mapping as StatusSuggestion::isBehind(), expressed per status.
                foreach (StatusSuggestion::milestonesAhead() as $status => $milestones) {
                    $w->orWhere(fn (Builder $one) => $one->where('status', $status)->whereExists(fn ($sof) => $sof
                        ->selectRaw('1')
                        ->from('sof_events')
                        ->join('sof_event_types', 'sof_event_types.id', '=', 'sof_events.sof_event_type_id')
                        ->whereColumn('sof_events.operation_id', 'operations.id')
                        ->whereNull('sof_events.deleted_at')
                        ->where('sof_events.port_side', PortSide::Discharge->value)
                        ->where('sof_events.occurred_at', '<=', $now)
                        ->whereIn('sof_event_types.milestone', $milestones)));
                }
            }));
    }
}
