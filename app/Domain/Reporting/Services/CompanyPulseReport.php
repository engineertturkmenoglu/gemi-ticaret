<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reporting\Enums\ReportingPeriod;
use App\Domain\Reporting\ValueObjects\CompanyPulse;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Invoice;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;

/**
 * The owner's own question, which no operation screen answers: how much work did we finish this month,
 * how much are we carrying right now, how much cargo actually moved, and what is still owed to us.
 *
 * Every figure is a bounded aggregate over evidence already recorded — the same rows the operation
 * screens read — so the home page can never disagree with them. Money is only gathered for someone
 * allowed to see money.
 */
final readonly class CompanyPulseReport
{
    /** Finished operations read for their result in one period; beyond this the figure is a sample. */
    private const int RESULT_LIMIT = 50;

    private const int MONTHS = 12;

    public function __construct(
        private ConnectionInterface $db,
        private OperationPnl $pnl,
        private MoneyConverter $converter,
        private CaseCalendar $calendar,
        private TimezoneResolver $timezones,
        private TenantContext $tenant,
    ) {}

    public function for(ReportingPeriod $period, bool $withMoney, ?CarbonImmutable $now = null): CompanyPulse
    {
        $company = $this->tenant->requireCompany();
        $currency = $company->reporting_currency;
        $now ??= CarbonImmutable::now('UTC');
        $zone = $this->timezones->forViewer(null, $company);
        [$from, $to] = $period->bounds($now, $zone);
        [$before, $beforeTo] = $period->previousBounds($now, $zone);

        $gaps = [];
        $zero = Money::zero($currency);

        $byStatus = $this->db->table('operations')->where('company_id', $company->id)
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $count = fn (OperationStatus ...$statuses): int => array_sum(array_map(
            fn (OperationStatus $status): int => (int) ($byStatus[$status->value] ?? 0), $statuses));

        $claimed = $zero;
        $invoiced = $zero;
        $result = $zero;
        $unconverted = 0;

        if ($withMoney) {
            [$claimed, $invoiced, $result, $unconverted] = $this->money($company->id, $currency, $from, $to, $now, $gaps);
        }

        $series = $this->series($company->id, $now, $zone, $withMoney ? $currency : null, $unconverted);

        return new CompanyPulse(
            period: $period,
            from: $from,
            to: $to,
            currency: $currency,
            completed: $this->completedBetween($company->id, $from, $to),
            completedBefore: $this->completedBetween($company->id, $before, $beforeTo),
            // What is under way right now, and what is waiting to start.
            active: $count(OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging),
            upcoming: $count(OperationStatus::Draft, OperationStatus::Planned, OperationStatus::Nominated),
            delivered: $this->deliveredBetween($company->id, $from, $to),
            deliveredBefore: $this->deliveredBetween($company->id, $before, $beforeTo),
            trips: $this->tripsBetween($company->id, $from, $to),
            tripsBefore: $this->tripsBetween($company->id, $before, $beforeTo),
            openExceptions: Anomaly::query()->active()->count(),
            openClaims: CaseFile::query()->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->count(),
            timeBarsAtRisk: CaseFile::query()->whereNotNull('time_bar_on')
                ->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])
                ->whereDate('time_bar_on', '<=', $this->calendar->today()->addDays(14))->count(),
            invoicesWaiting: Invoice::query()->where('status', InvoiceStatus::Received)->count(),
            claimed: $claimed,
            invoicedWaiting: $invoiced,
            result: $result,
            showsMoney: $withMoney,
            series: $series,
            gaps: $unconverted > 0 ? [...$gaps, 'reporting.gaps.unconverted'] : $gaps,
        );
    }

    /**
     * Operations that reached "completed" inside the window — the company's own definition of a
     * finished job, taken from the status history rather than from where an operation stands now.
     */
    private function completedBetween(int $companyId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return $this->db->table('operation_status_changes')
            ->where('company_id', $companyId)
            ->where('to_status', OperationStatus::Completed->value)
            ->whereBetween('changed_at', [$from, $to])
            ->distinct()->count('operation_id');
    }

    private function deliveredBetween(int $companyId, CarbonImmutable $from, CarbonImmutable $to): Quantity
    {
        $total = $this->db->table('measurement_events as m')
            ->join('transport_legs as l', 'l.id', '=', 'm.transport_leg_id')
            ->where('m.company_id', $companyId)
            ->where('m.point', MeasurementPoint::WeighbridgeDestination->value)
            ->whereNull('m.superseded_at')
            ->where('l.status', LegStatus::Delivered->value)
            ->whereBetween('m.measured_at', [$from, $to])
            ->sum('m.quantity_base');

        return Quantity::fromStorage((string) ($total ?: '0'), Dimension::Mass);
    }

    private function tripsBetween(int $companyId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return $this->db->table('transport_legs')
            ->where('company_id', $companyId)
            ->where('status', '!=', LegStatus::Cancelled->value)
            ->whereBetween('departed_at', [$from, $to])
            ->count();
    }

    /**
     * Twelve calendar months, each bounded in the company's own time zone so a month is a month and
     * not a 24-hour offset from one — counted in a single pass per figure.
     *
     * With a currency (a reader who may see money) each month also carries what the operations finished in
     * it made, read through the same P&L the operation screen shows; a line without a rate is a gap.
     *
     * @return list<array{month: string, label: string, completed: int, delivered: Quantity, trips: int, result: ?Money}>
     */
    private function series(int $companyId, CarbonImmutable $now, DateTimeZone $zone, ?string $currency, int &$unconverted): array
    {
        $local = $now->setTimezone($zone)->startOfMonth();
        $months = [];
        for ($back = self::MONTHS - 1; $back >= 0; $back--) {
            $start = $local->subMonths($back);
            $start->settings(['locale' => app()->getLocale()]);
            $months[] = [
                'key' => $start->format('Y-m'),
                'label' => $start->isoFormat('MMM'),
                'from' => $start->utc(),
                'to' => $start->addMonth()->utc(),
            ];
        }

        // Finished operations are few enough to bucket in PHP; the delivered tonnage is a sum per
        // month, because a year of weighbridge rows is not something a home page should load.
        $completions = $this->db->table('operation_status_changes')
            ->where('company_id', $companyId)
            ->where('to_status', OperationStatus::Completed->value)
            ->whereBetween('changed_at', [$months[0]['from'], $months[self::MONTHS - 1]['to']])
            ->distinct()
            ->pluck('changed_at', 'operation_id');

        $results = [];
        if ($currency !== null) {
            foreach (Operation::query()->whereIn('id', $completions->keys())->orderByDesc('id')->limit(self::RESULT_LIMIT)->get() as $operation) {
                $pnl = $this->pnl->for($operation, $currency, $now);
                $unconverted += count($pnl->unconverted);
                $results[$operation->id] = $pnl->result;
            }
        }

        $series = [];
        foreach ($months as $month) {
            $completed = 0;
            $result = $currency !== null ? Money::zero($currency) : null;
            foreach ($completions as $operationId => $changedAt) {
                $at = CarbonImmutable::parse((string) $changedAt, 'UTC');
                if ($at->greaterThanOrEqualTo($month['from']) && $at->lessThan($month['to'])) {
                    $completed++;
                    if ($result !== null && isset($results[$operationId])) {
                        $result = $result->plus($results[$operationId]);
                    }
                }
            }

            $series[] = [
                'month' => $month['key'],
                'label' => $month['label'],
                'completed' => $completed,
                'delivered' => $this->deliveredBetween($companyId, $month['from'], $month['to']),
                'trips' => $this->tripsBetween($companyId, $month['from'], $month['to']),
                'result' => $result,
            ];
        }

        return $series;
    }

    /**
     * @param  list<string>  $gaps
     * @return array{0: Money, 1: Money, 2: Money, 3: int}
     */
    private function money(int $companyId, string $currency, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now, array &$gaps): array
    {
        $zero = Money::zero($currency);
        $unconverted = 0;
        $convert = function (?Money $money, CarbonImmutable $on, ?ExchangeRate $booked = null) use ($currency, &$unconverted): ?Money {
            if ($money === null) {
                return null;
            }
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

        $claimed = $zero;
        foreach (CaseFile::query()->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->get() as $case) {
            $amount = $convert($case->claimed(), $case->submitted_at ?? $case->created_at ?? $now, $case->bookedRate());
            $claimed = $amount instanceof Money ? $claimed->plus($amount) : $claimed;
        }

        $invoiced = $zero;
        foreach (Invoice::query()->where('status', InvoiceStatus::Received)->get() as $invoice) {
            // An invoice booked at a rate is converted at that rate, not at today's.
            $booked = $this->converter->tryConvertBooked($invoice->money(), $invoice->bookedRate(), $currency, $invoice->issue_date);
            $amount = $booked?->converted;
            if ($booked === null) {
                $unconverted++;
            }
            $invoiced = $amount instanceof Money ? $invoiced->plus($amount) : $invoiced;
        }

        // What the jobs finished in this window actually made.
        $finished = Operation::query()
            ->whereIn('id', $this->db->table('operation_status_changes')
                ->where('company_id', $companyId)
                ->where('to_status', OperationStatus::Completed->value)
                ->whereBetween('changed_at', [$from, $to])
                ->distinct()->pluck('operation_id'))
            ->orderByDesc('id')->limit(self::RESULT_LIMIT + 1)->get();

        if ($finished->count() > self::RESULT_LIMIT) {
            $gaps[] = 'reporting.gaps.result_limit';
            $finished = $finished->take(self::RESULT_LIMIT);
        }

        $result = $zero;
        foreach ($finished as $operation) {
            $pnl = $this->pnl->for($operation, $currency, $now);
            $result = $result->plus($pnl->result);
            $unconverted += count($pnl->unconverted);
        }

        return [$claimed, $invoiced, $result, $unconverted];
    }
}
