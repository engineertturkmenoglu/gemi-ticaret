<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Logistics\Services\CargoChainReport;
use App\Domain\Logistics\ValueObjects\CargoChainLink;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Reporting\ValueObjects\VesselRecord;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * One vessel's record across her voyages with us. Read through the services that own each figure — progress
 * for what she discharged and how fast, the saved laytime calculations for demurrage, the P&L for the result —
 * so a vessel page can never tell a different story from the operation behind it.
 *
 * Money is only gathered when the caller may see money; a reader with operations rights but no finance rights
 * gets the sailing record and nothing about what it earned.
 */
final readonly class VesselRecordReport
{
    /** Voyages read in full. Beyond this the record is a recent sample and says so. */
    private const int VOYAGE_LIMIT = 25;

    public function __construct(
        private OperationProgressReport $progress,
        private CargoChainReport $chain,
        private OperationPnl $pnl,
        private MoneyConverter $converter,
        private TenantContext $tenant,
    ) {}

    public function for(Vessel $vessel, bool $withMoney): VesselRecord
    {
        $currency = $this->tenant->requireCompany()->reporting_currency;
        $zero = Money::zero($currency);
        $now = CarbonImmutable::now('UTC');
        $gaps = [];
        $unconverted = 0;

        // A figure booked at a rate is converted at that rate; anything else asks the stored table.
        $convert = function (Money $money, CarbonImmutable $on, ?ExchangeRate $booked = null) use ($currency, &$unconverted): ?Money {
            if ($money->currency === $currency) {
                return $money;
            }
            $converted = $this->converter->tryConvertBooked($money, $booked, $currency, $on);
            if ($converted === null) {
                $unconverted++;

                return null;
            }

            return $converted->converted;
        };

        // Her voyages are the operations she is a parcel of — including those she shares with another ship.
        $operations = Operation::query()
            ->whereHas('operationVessels', fn ($query) => $query->where('vessel_id', $vessel->id))
            ->with(['commodity', 'loadPort', 'dischargePort', 'operationVessels'])
            ->orderByDesc('id')->limit(self::VOYAGE_LIMIT)->get();

        $voyages = [];
        $cargo = null;
        $rates = [];
        $demurrage = $despatch = $result = $zero;
        $exceptionsTotal = 0;

        foreach ($operations as $operation) {
            $progress = $this->progress->for($operation, $now);

            // On a shared operation only her own parcel counts: her papers, her trucks, her rate is
            // not knowable from a berth she shared, so it is left out rather than guessed.
            $shared = $operation->operationVessels->count() > 1;
            $link = $shared ? $this->linkFor($operation, $vessel->id) : null;
            $reference = $shared ? $link?->reference : $progress->reference;
            $discharged = $shared && $link !== null ? $link->portNet : $progress->discharged;
            $perDay = $shared ? null : $progress->averagePerDay;

            if ($reference !== null && ($cargo === null || $cargo->dimension === $reference->dimension)) {
                $cargo = $cargo === null ? $reference : $cargo->plus($reference);
            }
            if ($perDay !== null && $perDay->base->isPositive()) {
                $rates[] = $perDay;
            }

            $exceptions = $progress->exceptionCount();
            $exceptionsTotal += $exceptions;

            $voyageDemurrage = $voyageDespatch = $voyageResult = null;
            if ($withMoney) {
                /** @var LaytimeCalculation|null $calculation */
                $calculation = LaytimeCalculation::query()->where('operation_id', $operation->id)->latest('id')->first();
                if ($calculation !== null) {
                    $money = $calculation->demurrage();
                    if ($money !== null && $money->amount->isPositive() && ($converted = $convert($money, $calculation->ended_at, $calculation->bookedRate())) !== null) {
                        $voyageDemurrage = $converted;
                        $demurrage = $demurrage->plus($converted);
                    }
                    $saved = $calculation->despatch();
                    if ($saved !== null && $saved->amount->isPositive() && ($converted = $convert($saved, $calculation->ended_at, $calculation->bookedRate())) !== null) {
                        $voyageDespatch = $converted;
                        $despatch = $despatch->plus($converted);
                    }
                }

                $pnl = $this->pnl->for($operation, $currency, $now);
                if (! $pnl->revenue->isZero() || ! $pnl->cost->isZero()) {
                    $voyageResult = $pnl->result;
                    $result = $result->plus($pnl->result);
                    $unconverted += count($pnl->unconverted);
                }
            }

            $voyages[] = [
                'reference' => $operation->reference,
                'ulid' => $operation->ulid,
                'title' => $operation->title,
                'route' => $operation->loadPort->unlocode.' → '.$operation->dischargePort->unlocode,
                'cargo' => $operation->commodity->name,
                'status' => $operation->status->value,
                'statusLabel' => $operation->status->label(),
                'quantity' => $reference,
                'discharged' => $discharged,
                'perDay' => $perDay,
                'shared' => $shared,
                'demurrage' => $voyageDemurrage,
                'despatch' => $voyageDespatch,
                'result' => $voyageResult,
                'exceptions' => $exceptions,
                'startedOn' => $operation->status_changed_at,
            ];
        }

        $operationIds = $operations->modelKeys();
        $claims = $operationIds === []
            ? collect()
            : CaseFile::query()->whereIn('operation_id', $operationIds)
                ->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->get();

        $claimed = $zero;
        if ($withMoney) {
            foreach ($claims as $claim) {
                $money = $claim->claimed();
                if ($money !== null && ($converted = $convert($money, $claim->submitted_at ?? $claim->created_at ?? $now, $claim->bookedRate())) !== null) {
                    $claimed = $claimed->plus($converted);
                }
            }
        }

        $openExceptions = $operationIds === []
            ? 0
            : Anomaly::query()->whereIn('operation_id', $operationIds)->active()->count();

        if ($operations->count() === self::VOYAGE_LIMIT) {
            $gaps[] = 'reporting.gaps.voyage_limit';
        }
        if ($unconverted > 0) {
            $gaps[] = 'reporting.gaps.unconverted';
        }

        return new VesselRecord(
            currency: $currency,
            voyages: $voyages,
            voyageCount: $operations->count(),
            activeCount: $operations->filter(fn (Operation $operation) => ! $operation->status->isTerminal()
                && $operation->status->value !== 'completed' && $operation->status->value !== 'reconciled')->count(),
            cargoCarried: $cargo,
            averagePerDay: $this->average($rates),
            demurrage: $demurrage,
            despatch: $despatch,
            openClaims: $claims->count(),
            claimed: $claimed,
            openExceptions: $openExceptions,
            result: $result,
            showsMoney: $withMoney,
            gaps: $gaps,
        );
    }

    /**
     * Her link in the operation's chain, when she is one of several ships on it.
     */
    private function linkFor(Operation $operation, int $vesselId): ?CargoChainLink
    {
        $parcel = $operation->operationVessels->firstWhere('vessel_id', $vesselId);
        if ($parcel === null) {
            return null;
        }

        foreach ($this->chain->for($operation)->links as $link) {
            if ($link->parcelUlid === $parcel->ulid) {
                return $link;
            }
        }

        return null;
    }

    /**
     * @param  list<Quantity>  $rates
     */
    private function average(array $rates): ?Quantity
    {
        if ($rates === []) {
            return null;
        }
        $total = BigDecimal::zero();
        foreach ($rates as $rate) {
            $total = $total->plus($rate->base);
        }

        return Quantity::fromStorage($total->dividedBy(count($rates), 3, RoundingMode::HalfUp)->toString(), Dimension::Mass);
    }
}
