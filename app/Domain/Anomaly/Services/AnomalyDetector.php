<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Services;

use App\Domain\Anomaly\Enums\AnomalyRule as Rule;
use App\Domain\Anomaly\Enums\AnomalySeverity as Severity;
use App\Domain\Anomaly\ValueObjects\DetectedAnomaly;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Cargo\Services\ToleranceProfileResolver;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Enums\PhotoVerificationStatus;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Models\CaseFile;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\PhotoEvidence;
use App\Models\SanctionsScreening;
use App\Models\TransportLeg;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Deterministic exception rules over an operation's current evidence. Reads only; SyncAnomalies
 * turns the findings into stored anomalies.
 */
final readonly class AnomalyDetector
{
    private const int MIN_DELIVERED_FOR_TRANSIT_NORM = 5;

    private const int MIN_TRANSIT_THRESHOLD_MINUTES = 120;

    public function __construct(
        private ToleranceProfileResolver $profiles,
        private ToleranceCalculator $tolerances,
        private ReconciliationEngine $engine,
        private VesselFigureSelector $figures,
        private CaseCalendar $calendar,
        private InvoiceReconciliation $invoiceCheck,
    ) {}

    /**
     * @return list<DetectedAnomaly>
     */
    public function detect(Operation $operation, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);

        /** @var Collection<int, TransportLeg> $legs */
        $legs = $operation->transportLegs()->where('status', '!=', LegStatus::Cancelled)
            ->with(['asset:id,capacity_kg', 'measurements' => fn ($q) => $q->whereNull('superseded_at')->with('photoEvidence')])
            ->orderBy('sequence')->get();

        return [
            ...$this->legVariances($operation, $legs),
            ...$this->overdue($legs, $now),
            ...$this->unregistered($legs),
            ...$this->overCapacity($legs),
            ...$this->photos($legs),
            ...$this->duplicateTickets($legs),
            ...$this->deadfreight($operation),
            ...$this->reconciliation($operation),
            ...$this->timeBars($operation),
            ...$this->invoices($operation),
            ...$this->sanctions($operation),
        ];
    }

    /**
     * @param  Collection<int, TransportLeg>  $legs
     * @return list<DetectedAnomaly>
     */
    private function legVariances(Operation $operation, Collection $legs): array
    {
        $profile = $this->profiles->resolve(ToleranceScope::Leg, $operation->commodity, $operation->loadPort, $operation->dischargePort);
        if ($profile === null) {
            return [];
        }

        $found = [];
        foreach ($legs as $leg) {
            $port = $leg->measurementAt(MeasurementPoint::WeighbridgePort);
            $destination = $leg->measurementAt(MeasurementPoint::WeighbridgeDestination);
            if ($leg->status !== LegStatus::Delivered || $port === null || $destination === null || $port->dimension !== Dimension::Mass) {
                continue;
            }

            $variance = $destination->quantity()->minus($port->quantity());
            $evaluation = $this->tolerances->evaluate($profile, $port->quantity(), $variance);
            if ($evaluation->withinTolerance) {
                continue;
            }

            $pct = $port->quantity()->isZero() ? BigDecimal::zero() : $variance->base->multipliedBy(100)->dividedBy($port->quantity()->base, 2, RoundingMode::HalfUp);
            $shortage = $variance->base->isNegative();
            $abs = $pct->abs();
            $severity = $shortage
                ? match (true) {
                    $abs->isGreaterThanOrEqualTo(5) => Severity::Critical,
                    $abs->isGreaterThanOrEqualTo(2) => Severity::High,
                    $abs->isGreaterThanOrEqualTo(1) => Severity::Medium,
                    default => Severity::Low,
                }
            : ($abs->isGreaterThanOrEqualTo(1) ? Severity::High : Severity::Medium);

            $found[] = new DetectedAnomaly($shortage ? Rule::LegShortage : Rule::LegGain, 'transport_leg', $leg->id, $severity, [
                'vehicle' => (string) $leg->vehicle_display,
                'sequence' => $leg->sequence,
                'variance_kg' => $variance->toStorage(),
                'variance_pct' => $pct->toString(),
                'allowed_kg' => ($shortage ? $evaluation->allowedShortage : $evaluation->allowedExcess)->toStorage(),
            ], $variance);
        }

        return $found;
    }

    /**
     * In transit far longer than the operation's own delivered trips took (3 × median, at least two
     * hours), or than the configured default while too few trips are delivered to know the norm.
     *
     * @param  Collection<int, TransportLeg>  $legs
     * @return list<DetectedAnomaly>
     */
    private function overdue(Collection $legs, CarbonImmutable $now): array
    {
        $durations = $legs->filter(fn (TransportLeg $l) => $l->status === LegStatus::Delivered && $l->departed_at !== null && $l->arrived_at !== null)
            ->map(fn (TransportLeg $l) => (int) $l->departed_at?->diffInMinutes($l->arrived_at))
            ->sort()->values();

        $threshold = $durations->count() >= self::MIN_DELIVERED_FOR_TRANSIT_NORM
            ? max(3 * (int) $durations->median(), self::MIN_TRANSIT_THRESHOLD_MINUTES)
            : 60 * (int) config('cargoflow.anomalies.default_transit_hours', 24);

        $found = [];
        foreach ($legs as $leg) {
            if ($leg->status !== LegStatus::InTransit || $leg->departed_at === null) {
                continue;
            }
            $minutes = (int) $leg->departed_at->diffInMinutes($now);
            if ($minutes <= $threshold) {
                continue;
            }

            $found[] = new DetectedAnomaly(Rule::OverdueInTransit, 'transport_leg', $leg->id, $minutes > 2 * $threshold ? Severity::High : Severity::Medium, [
                'vehicle' => (string) $leg->vehicle_display,
                'sequence' => $leg->sequence,
                'elapsed_hours' => BigDecimal::of($minutes)->dividedBy(60, 1, RoundingMode::HalfUp)->toString(),
                'threshold_hours' => BigDecimal::of($threshold)->dividedBy(60, 1, RoundingMode::HalfUp)->toString(),
            ]);
        }

        return $found;
    }

    /**
     * @param  Collection<int, TransportLeg>  $legs
     * @return list<DetectedAnomaly>
     */
    private function unregistered(Collection $legs): array
    {
        return array_values($legs->filter(fn (TransportLeg $l) => $l->asset_id === null)
            ->map(fn (TransportLeg $l) => new DetectedAnomaly(Rule::UnregisteredVehicle, 'transport_leg', $l->id, Severity::Low, [
                'vehicle' => (string) $l->vehicle_display, 'sequence' => $l->sequence,
            ]))->all());
    }

    /**
     * @param  Collection<int, TransportLeg>  $legs
     * @return list<DetectedAnomaly>
     */
    private function overCapacity(Collection $legs): array
    {
        $found = [];
        foreach ($legs as $leg) {
            $port = $leg->measurementAt(MeasurementPoint::WeighbridgePort);
            $capacity = $leg->asset?->capacity_kg;
            if ($port === null || $capacity === null || $port->dimension !== Dimension::Mass) {
                continue;
            }
            // 2 % margin for weighbridge accuracy.
            if (BigDecimal::of($port->quantity_base)->isGreaterThan(BigDecimal::of($capacity)->multipliedBy('1.02'))) {
                $found[] = new DetectedAnomaly(Rule::OverCapacity, 'measurement_event', $port->id, Severity::Medium, [
                    'vehicle' => (string) $leg->vehicle_display, 'sequence' => $leg->sequence,
                    'net_kg' => $port->quantity_base, 'capacity_kg' => BigDecimal::of($capacity)->toScale(3)->toString(),
                ], Quantity::fromStorage($port->quantity_base, Dimension::Mass));
            }
        }

        return $found;
    }

    /**
     * @param  Collection<int, TransportLeg>  $legs
     * @return list<DetectedAnomaly>
     */
    private function photos(Collection $legs): array
    {
        $serious = [PhotoFlag::PhotoReused->value, PhotoFlag::DestinationAtPort->value, PhotoFlag::EditingSoftware->value, PhotoFlag::ModifiedAfterCapture->value];
        $found = [];
        foreach ($legs as $leg) {
            foreach ($leg->measurements as $measurement) {
                foreach ($measurement->photoEvidence as $evidence) {
                    /** @var PhotoEvidence $evidence */
                    if ($evidence->status !== PhotoVerificationStatus::Review) {
                        continue;
                    }
                    $found[] = new DetectedAnomaly(Rule::PhotoEvidenceReview, 'photo_evidence', $evidence->id,
                        array_intersect($evidence->flags, $serious) !== [] ? Severity::High : Severity::Medium, [
                            'vehicle' => (string) $leg->vehicle_display, 'sequence' => $leg->sequence,
                            'flags' => implode(',', $evidence->flags),
                        ]);
                }
            }
        }

        return $found;
    }

    /**
     * The same ticket number on several current weighings at the same point: every later use is flagged.
     *
     * @param  Collection<int, TransportLeg>  $legs
     * @return list<DetectedAnomaly>
     */
    private function duplicateTickets(Collection $legs): array
    {
        $firstUse = [];
        $found = [];
        foreach ($legs as $leg) {
            foreach ($leg->measurements->sortBy('id') as $measurement) {
                /** @var MeasurementEvent $measurement */
                if ($measurement->ticket_number === null || trim($measurement->ticket_number) === '') {
                    continue;
                }
                $key = $measurement->point->value.'|'.mb_strtoupper(trim($measurement->ticket_number));
                if (! isset($firstUse[$key])) {
                    $firstUse[$key] = $leg;

                    continue;
                }
                $found[] = new DetectedAnomaly(Rule::DuplicateTicket, 'measurement_event', $measurement->id, Severity::High, [
                    'vehicle' => (string) $leg->vehicle_display, 'sequence' => $leg->sequence, 'ticket' => $measurement->ticket_number,
                    'first_vehicle' => (string) $firstUse[$key]->vehicle_display, 'first_sequence' => $firstUse[$key]->sequence,
                ]);
            }
        }

        return $found;
    }

    /**
     * Loaded (BL) below the contract minimum: quantity × (1 − tolerance %).
     *
     * @return list<DetectedAnomaly>
     */
    private function deadfreight(Operation $operation): array
    {
        $notes = [];
        $found = [];
        $figures = $this->figures->current($operation);

        foreach ($operation->contracts()->whereIn('contract_type', [ContractType::Purchase, ContractType::Sales, ContractType::VoyageCharter])
            ->where('status', '!=', ContractStatus::Terminated)->whereNotNull('quantity_base')->get() as $contract) {
            /** @var Contract $contract */
            $contracted = $contract->quantity();
            if ($contracted === null) {
                continue;
            }
            $blFigure = $this->figures->pick($figures, VesselFigureKind::BillOfLading, $contracted->dimension, $notes);
            $declared = $operation->blQuantity();
            $loaded = $blFigure !== null ? $blFigure->quantity : ($declared !== null && $declared->dimension === $contracted->dimension ? $declared : null);
            if ($loaded === null) {
                continue;
            }

            $tolerance = BigDecimal::of($contract->quantity_tolerance_pct ?? '0');
            $minimum = $contracted->base->multipliedBy(BigDecimal::of(100)->minus($tolerance))->dividedBy(100, $contracted->dimension->storageScale(), RoundingMode::HalfUp);
            if ($loaded->base->isGreaterThanOrEqualTo($minimum)) {
                continue;
            }

            $shortfall = Quantity::fromStorage($minimum->minus($loaded->base)->toString(), $contracted->dimension);
            $shortfallPct = $shortfall->base->multipliedBy(100)->dividedBy($contracted->base, 2, RoundingMode::HalfUp);
            $found[] = new DetectedAnomaly(Rule::Deadfreight, 'contract', $contract->id, $shortfallPct->isGreaterThanOrEqualTo(5) ? Severity::High : Severity::Medium, [
                'contract' => $contract->reference,
                'contracted_qty' => $contracted->toStorage(),
                'minimum_qty' => Quantity::fromStorage($minimum->toString(), $contracted->dimension)->toStorage(),
                'loaded_qty' => $loaded->toStorage(),
                'shortfall_pct' => $shortfallPct->toString(),
                'dimension' => $contracted->dimension->value,
            ], $shortfall);
        }

        return $found;
    }

    /**
     * @return list<DetectedAnomaly>
     */
    private function reconciliation(Operation $operation): array
    {
        try {
            $result = $this->engine->reconcile($operation);
        } catch (ReconciliationNotPossible|ReconciliationNotAvailable) {
            return [];
        }

        if ($result->withinTolerance !== false) {
            return [];
        }

        return [new DetectedAnomaly(Rule::ReconciliationOutsideTolerance, 'operation', $operation->id,
            $result->stage === ReconciliationStage::Final ? Severity::High : Severity::Medium, [
                'comparison' => (string) $result->headlineKey,
                'variance_pct' => $result->variancePct->toScale(2, RoundingMode::HalfUp)->toString(),
                'stage' => $result->stage->value,
            ], $result->varianceAbs)];
    }

    /**
     * Claim deadlines (SPEC §4): receivable claims not yet submitted as their time bar approaches or passes, demurrage
     * receivables without a time bar, and counterparty claims received after theirs (which can be rejected).
     *
     * @return list<DetectedAnomaly>
     */
    private function timeBars(Operation $operation): array
    {
        $today = $this->calendar->today();
        $found = [];

        foreach (CaseFile::query()->where('operation_id', $operation->id)->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->get() as $case) {
            $context = ['case' => $case->ulid, 'reference' => $case->reference, 'title' => $case->title];
            $open = in_array($case->status, [CaseStatus::Open, CaseStatus::EvidenceGathering], true);

            if ($case->direction === ClaimDirection::Receivable && $open) {
                if ($case->time_bar_on === null) {
                    if ($case->type === CaseType::Demurrage) {
                        $found[] = new DetectedAnomaly(Rule::ClaimTimeBarUnknown, 'case_file', $case->id, Severity::Medium, $context);
                    }

                    continue;
                }

                $days = (int) CarbonImmutable::parse($today->toDateString(), 'UTC')->diffInDays($case->time_bar_on, false);
                $context += ['time_bar' => $case->time_bar_on->format('Y-m-d'), 'days_count' => abs($days)];
                if ($days < 0) {
                    $found[] = new DetectedAnomaly(Rule::ClaimTimeBarMissed, 'case_file', $case->id, Severity::Critical, $context);
                } elseif ($days <= 30) {
                    $found[] = new DetectedAnomaly(Rule::ClaimTimeBarApproaching, 'case_file', $case->id, match (true) {
                        $days <= 7 => Severity::Critical,
                        $days <= 14 => Severity::High,
                        default => Severity::Medium,
                    }, $context);
                }
            }

            if ($case->direction === ClaimDirection::Payable && $case->time_bar_on !== null && $case->submitted_at !== null
                && $case->submitted_at->setTimezone($operation->dischargePort->zone())->toDateString() > $case->time_bar_on->toDateString()) {
                $found[] = new DetectedAnomaly(Rule::ClaimAfterTimeBar, 'case_file', $case->id, Severity::High, $context + ['time_bar' => $case->time_bar_on->format('Y-m-d')]);
            }
        }

        return $found;
    }

    /**
     * Received or approved payable invoices that bill more than the tariffs, laytime or charter terms support.
     *
     * @return list<DetectedAnomaly>
     */
    private function invoices(Operation $operation): array
    {
        $found = [];

        foreach (Invoice::query()->where('operation_id', $operation->id)->where('direction', InvoiceDirection::Payable)
            ->whereIn('status', [InvoiceStatus::Received, InvoiceStatus::Approved])->with(['lines', 'counterparty'])->get() as $invoice) {
            $check = $this->invoiceCheck->for($invoice);
            foreach ($check['comparisons'] as $comparison) {
                if (! $comparison->isOverbilled()) {
                    continue;
                }
                $pct = $comparison->variancePct?->abs();
                $found[] = new DetectedAnomaly(Rule::InvoiceOverbilling, 'invoice', $invoice->id, match (true) {
                    $pct === null => Severity::Medium,
                    $pct->isGreaterThanOrEqualTo(10) => Severity::Critical,
                    $pct->isGreaterThanOrEqualTo(3) => Severity::High,
                    default => Severity::Medium,
                }, [
                    'invoice' => $invoice->number,
                    'counterparty' => $invoice->counterparty->name,
                    'category' => $comparison->category->label(),
                    'billed' => $comparison->billed->format(),
                    'expected' => $comparison->expected?->format() ?? '—',
                    'variance_pct' => $pct?->toString() ?? '0',
                ]);
            }
        }

        return $found;
    }

    /**
     * A party on this operation whose screening matched a list and nobody has looked at yet. The exception
     * blocks nothing — it puts the match in front of a person, which is the whole point of screening.
     *
     * @return list<DetectedAnomaly>
     */
    private function sanctions(Operation $operation): array
    {
        $operation->loadMissing(['vessel', 'supplier', 'buyer']);
        $subjects = [];
        foreach ([$operation->vessel, $operation->supplier, $operation->buyer] as $party) {
            if ($party !== null) {
                $subjects[$party->getMorphClass()][] = $party->getKey();
            }
        }
        foreach ($operation->transportLegs()->whereNotNull('carrier_id')->distinct()->pluck('carrier_id') as $carrierId) {
            $subjects['counterparty'][] = (int) $carrierId;
        }
        if ($subjects === []) {
            return [];
        }

        $found = [];
        $screenings = SanctionsScreening::query()
            ->where('outcome', ScreeningOutcome::Hit)
            ->where(function ($query) use ($subjects): void {
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn ($q) => $q->where('subject_type', $type)->whereIn('subject_id', array_unique($ids)));
                }
            })
            ->orderByDesc('screened_at')->get()
            ->unique(fn (SanctionsScreening $screening) => $screening->subject_type.':'.$screening->subject_id);

        foreach ($screenings as $screening) {
            $found[] = new DetectedAnomaly(Rule::SanctionsHit, 'sanctions_screening', $screening->id, Severity::Critical, [
                'name' => $screening->screened_name,
                'matches' => $screening->match_count,
                'list' => $screening->matches()[0]->list ?? '—',
                'version' => $screening->list_version,
            ]);
        }

        return $found;
    }
}
