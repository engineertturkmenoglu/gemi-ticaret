<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Anomaly;
use App\Models\Company;
use App\Models\Operation;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;

/**
 * Monday morning's letter to the owner: the week that just ended against the one before it, what is under way, what
 * needs someone, and — for a reader allowed to see money — what the week made and what demurrage is running.
 *
 * A week is Monday 00:00 to Monday 00:00 in the company's own time zone. Every figure is read through the service
 * that owns it (the home page's pulse, the executive portfolio, the operations board), so the e-mail can never say
 * something the screens do not.
 */
final readonly class WeeklySummaryReport
{
    public function __construct(
        private CompanyPulseReport $pulse,
        private PortfolioReport $portfolio,
        private OperationBoardReport $board,
        private OperationPnl $pnl,
        private ConnectionInterface $db,
    ) {}

    /**
     * The window that ended at the most recent Monday 00:00 local, as UTC instants.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function lastWeek(CarbonImmutable $now, DateTimeZone $zone): array
    {
        $end = $now->setTimezone($zone)->startOfWeek(CarbonImmutable::MONDAY);

        return [$end->subWeek()->utc(), $end->utc()];
    }

    /**
     * @return array<string, mixed>
     */
    public function for(Company $company, CarbonImmutable $now): array
    {
        $zone = new DateTimeZone($company->default_timezone);
        [$from, $to] = self::lastWeek($now, $zone);
        [$before, $beforeTo] = [$from->subWeek(), $from];
        $currency = $company->reporting_currency;

        $finishedIds = $this->db->table('operation_status_changes')->where('company_id', $company->id)
            ->where('to_status', OperationStatus::Completed->value)->whereBetween('changed_at', [$from, $to])
            ->distinct()->pluck('operation_id')->all();
        $finished = Operation::query()->whereIn('id', $finishedIds)->with('vessel:id,name')->orderBy('reference')->get();

        $result = Money::zero($currency);
        $results = [];
        foreach ($finished as $operation) {
            $pnl = $this->pnl->for($operation, $currency, $now);
            $result = $result->plus($pnl->result);
            $results[$operation->id] = $pnl;
        }

        $portfolio = $this->portfolio->summary($now);
        $exceptions = [];
        foreach (Anomaly::query()->active()->toBase()->selectRaw('severity, count(*) as total')->groupBy('severity')->get() as $row) {
            $exceptions[(string) $row->severity] = (int) $row->total;
        }

        return [
            'company' => $company,
            'zone' => $zone,
            'from' => $from->setTimezone($zone),
            'to' => $to->setTimezone($zone)->subSecond(),
            'currency' => $currency,
            'completed' => $this->pulse->completedBetween($company->id, $from, $to),
            'completedBefore' => $this->pulse->completedBetween($company->id, $before, $beforeTo),
            'delivered' => $this->pulse->deliveredBetween($company->id, $from, $to),
            'deliveredBefore' => $this->pulse->deliveredBetween($company->id, $before, $beforeTo),
            'trips' => $this->pulse->tripsBetween($company->id, $from, $to),
            'tripsBefore' => $this->pulse->tripsBetween($company->id, $before, $beforeTo),
            'finished' => $finished,
            'finishedResults' => $results,
            'result' => $result,
            'underWay' => array_values(array_filter($this->board->rows(8, $now), fn (array $row) => $row['underWay'])),
            'exceptions' => $exceptions,
            'timeBars' => array_values(array_filter($portfolio->timeBars, fn (array $bar) => $bar['days'] <= 14)),
            'demurrage' => $portfolio->demurrageExposure,
            'onDemurrage' => $portfolio->onDemurrage,
            'invoicesWaiting' => count($portfolio->invoicesToApprove),
        ];
    }
}
