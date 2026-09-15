<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Services;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Laytime\Enums\LaytimeOverrideField as Field;
use App\Domain\Laytime\Exceptions\LaytimeNotPossible;
use App\Domain\Laytime\ValueObjects\LaytimeAllowance;
use App\Domain\Laytime\ValueObjects\LaytimeInputs;
use App\Domain\Laytime\ValueObjects\LaytimePeriod;
use App\Domain\Laytime\ValueObjects\LoadedLaytime;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofMilestone;
use App\Models\Contract;
use App\Models\LaytimeOverride;
use App\Models\Operation;
use App\Models\SofEvent;
use Carbon\CarbonImmutable;

/**
 * Builds laytime inputs for one port side from the operation's charter/sale terms and statement of facts, then
 * applies active manual overrides (latest wins for single facts). Only current tenant data is read.
 */
final readonly class LaytimeInputsLoader
{
    private const array TERMS_PRIORITY = [ContractType::VoyageCharter, ContractType::ContractOfAffreightment, ContractType::Purchase, ContractType::Sales];

    public function __construct(private VesselFigureSelector $figures) {}

    public function load(Operation $operation, PortSide $side, ?CarbonImmutable $now = null): LoadedLaytime
    {
        $now ??= CarbonImmutable::now('UTC');
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);

        $contract = $this->terms($operation);
        $missing = [];
        if ($contract === null) {
            throw new LaytimeNotPossible(['laytime_terms']);
        }

        $events = SofEvent::query()->where('operation_id', $operation->id)->where('port_side', $side)->with('type')->orderBy('occurred_at')->orderBy('id')->get();
        $first = fn (SofMilestone $m): ?SofEvent => $events->first(fn (SofEvent $e) => $e->type->milestone === $m);
        $factEvents = ['nor_tendered_at' => $first(SofMilestone::NorTendered), 'commenced_at' => $first(SofMilestone::CommencedCargo), 'completed_at' => $first(SofMilestone::CompletedCargo)];

        /** @var list<LaytimeOverride> $overrides */
        $overrides = LaytimeOverride::query()->where('operation_id', $operation->id)->where('port_side', $side)->active()->orderBy('id')->get()->all();
        $latest = [];
        foreach ($overrides as $override) {
            if ($override->field->isSingle()) {
                $latest[$override->field->value] = $override;
            }
        }
        $at = function (string $field, ?SofEvent $event) use ($latest): ?CarbonImmutable {
            $override = $latest[$field] ?? null;
            if ($override !== null) {
                return isset($override->new_value['at']) ? CarbonImmutable::parse((string) $override->new_value['at'], 'UTC') : null;
            }

            return $event?->occurred_at;
        };

        $nor = $at(Field::NorTenderedAt->value, $factEvents['nor_tendered_at']);
        $commenced = $at(Field::CommencedAt->value, $factEvents['commenced_at']);
        $completed = $at(Field::CompletedAt->value, $factEvents['completed_at']);
        if ($completed !== null && $completed->greaterThan($now)) {
            $completed = null;
        }
        $notice = isset($latest[Field::NoticeHours->value]) ? (int) $latest[Field::NoticeHours->value]->new_value['hours'] : (int) ($contract->notice_time_hours ?? 0);

        $allowance = $this->allowance($operation, $contract, $side, $latest[Field::AllowedHours->value] ?? null, $missing);
        if ($nor === null && $commenced === null) {
            $missing[] = 'nor_or_commencement';
        }
        if ($missing !== []) {
            throw new LaytimeNotPossible($missing);
        }
        /** @var LaytimeAllowance $allowance */
        $effects = [];
        foreach ($overrides as $override) {
            if ($override->field === Field::PeriodEffect && $override->sof_event_id !== null) {
                $effects[$override->sof_event_id] = LaytimeEffect::from((string) $override->new_value['effect']);
            }
        }

        $periods = [];
        $sofPeriods = [];
        $confidences = array_values(array_filter(array_map(fn (?SofEvent $e) => $e?->confidence, $factEvents)));
        foreach ($events as $event) {
            if (! $event->type->is_period) {
                continue;
            }
            $to = $event->ended_at ?? $completed ?? $now;
            if ($to->lessThanOrEqualTo($event->occurred_at)) {
                continue;
            }
            $effect = $effects[$event->id] ?? $event->type->laytime_effect;
            $periods[] = new LaytimePeriod($event->occurred_at, $to, $event->type->code, $effect, 'sof_event:'.$event->ulid, isset($effects[$event->id]));
            $sofPeriods[] = ['event' => $event, 'effect' => $effect, 'default' => $event->type->laytime_effect, 'to' => $to];
            $confidences[] = $event->confidence;
        }
        foreach ($overrides as $override) {
            if ($override->field === Field::ExtraPeriod) {
                $v = $override->new_value;
                $periods[] = new LaytimePeriod(CarbonImmutable::parse((string) $v['from'], 'UTC'), CarbonImmutable::parse((string) $v['to'], 'UTC'), 'manual:'.$override->ulid, LaytimeEffect::from((string) $v['effect']), 'laytime_override:'.$override->ulid, true);
            }
        }

        $inputs = new LaytimeInputs(
            zone: $operation->portFor($side)->zone(),
            basis: $contract->laytime_basis ?? throw new LaytimeNotPossible(['laytime_basis']),
            allowance: $allowance,
            norTenderedAt: $nor,
            noticeHours: $notice,
            commencedAt: $commenced,
            completedAt: $completed,
            periods: $periods,
            now: $now->startOfMinute(),
            demurrageRatePerDay: $contract->demurrageRate(),
            despatchRatePerDay: $contract->despatchRate(),
            confidences: $confidences,
            overrides: array_map(fn (LaytimeOverride $o) => ['id' => $o->ulid, 'field' => $o->field->value, 'event' => $o->sof_event_id !== null ? (string) $o->sof_event_id : null, 'new' => (string) json_encode($o->new_value)], $overrides),
        );

        return new LoadedLaytime($inputs, $contract, $factEvents, $sofPeriods, $overrides);
    }

    private function terms(Operation $operation): ?Contract
    {
        $contracts = $operation->contracts()->where('status', '!=', ContractStatus::Terminated)->whereNotNull('laytime_basis')->get()
            ->filter(fn (Contract $c) => $c->laytime_allowed_hours !== null || $c->discharge_rate_base !== null)
            ->sortBy(fn (Contract $c) => array_search($c->contract_type, self::TERMS_PRIORITY, true) === false ? 99 : array_search($c->contract_type, self::TERMS_PRIORITY, true));

        return $contracts->first();
    }

    /**
     * @param  list<string>  $missing
     */
    private function allowance(Operation $operation, Contract $contract, PortSide $side, ?LaytimeOverride $override, array &$missing): ?LaytimeAllowance
    {
        if ($override !== null) {
            return LaytimeAllowance::fixedHours((string) $override->new_value['hours']);
        }
        if ($contract->laytime_allowed_hours !== null) {
            return LaytimeAllowance::fixedHours($contract->laytime_allowed_hours);
        }

        // A contract rate is a discharge rate; load-side laytime needs a fixed allowance or an override.
        $unit = UnitOfMeasure::tryFrom((string) $contract->discharge_rate_unit);
        if ($side !== PortSide::Discharge || $unit === null || $contract->discharge_rate_base === null) {
            $missing[] = 'allowance';

            return null;
        }

        $rate = Quantity::fromStorage($contract->discharge_rate_base, $unit->dimension());
        $notes = [];
        $figure = $this->figures->pick($this->figures->current($operation), VesselFigureKind::BillOfLading, $rate->dimension, $notes);
        $declared = $operation->blQuantity();
        $quantity = $figure !== null ? $figure->quantity : ($declared !== null && $declared->dimension === $rate->dimension ? $declared : null);
        if ($quantity === null || ! $rate->base->isPositive()) {
            $missing[] = 'cargo_quantity';

            return null;
        }

        return LaytimeAllowance::atRate($quantity, $rate);
    }
}
