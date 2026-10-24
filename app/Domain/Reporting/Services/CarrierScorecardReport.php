<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reporting\Enums\ReportWindow;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\Counterparty;
use App\Models\Invoice;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * How each carrier performed over a window: trips and tonnes moved, the transit loss on what they delivered,
 * how often a trip went beyond the leg tolerance or got stuck in transit, the exceptions raised on their trips,
 * and — for a reader who may see money — whether their invoices matched their own tariff.
 *
 * The grade is a stated rule, not a judgement: it starts at 100 and loses points for loss rate, trips beyond
 * tolerance, stuck trips and overbilling, each capped, so a reader can recompute it from the row.
 */
final readonly class CarrierScorecardReport
{
    /** Points each factor can take away, and the level at which it takes all of them. */
    public const array PENALTIES = [
        'loss' => ['points' => 40, 'at' => '0.5'],       // average shortage, % of tonnes delivered
        'beyond' => ['points' => 30, 'at' => '10'],      // trips beyond leg tolerance, % of delivered trips
        'overdue' => ['points' => 20, 'at' => '5'],      // trips found stuck in transit, % of trips
        'overbilled' => ['points' => 10, 'at' => '1'],   // any invoice above the tariff
    ];

    /** Invoices read for the tariff comparison in one window; beyond this the figure is a sample and says so. */
    private const int INVOICE_LIMIT = 500;

    public function __construct(
        private ConnectionInterface $db,
        private LegWeighings $legs,
        private InvoiceReconciliation $invoiceCheck,
        private MoneyConverter $converter,
        private TimezoneResolver $timezones,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array{
     *     window: ReportWindow, from: CarbonImmutable|null, to: CarbonImmutable, currency: string, unconverted: int, invoicesCapped: bool,
     *     carriers: list<array{
     *         id: int, ulid: string, name: string, trips: int, delivered: int, loaded: Quantity, deliveredPort: Quantity, loss: Quantity,
     *         lossPct: BigDecimal|null, beyond: int, beyondPct: BigDecimal|null, overdue: int, overduePct: BigDecimal|null,
     *         exceptions: int, openExceptions: int, byRule: array<string, int>,
     *         invoices: int, billed: Money, expected: Money, overbilledInvoices: int, overbilledAmount: Money,
     *         score: int, grade: string
     *     }>
     * }
     */
    public function for(ReportWindow $window, bool $withMoney, ?CarbonImmutable $now = null): array
    {
        $company = $this->tenant->requireCompany();
        $currency = $company->reporting_currency;
        $now ??= CarbonImmutable::now('UTC');
        [$from, $to] = $window->bounds($now, $this->timezones->forViewer(null, $company));
        $delivered = LegStatus::Delivered->value;

        $trips = $this->db->table($this->legs->query($company->id, $from, $to), 'w')
            ->leftJoinSub($this->legs->beyondTolerance($company->id), 'b', 'b.subject_id', '=', 'w.id')
            ->whereNotNull('w.carrier_id')
            ->groupBy('w.carrier_id')
            ->select('w.carrier_id')
            ->selectRaw('count(*) as trips')
            ->selectRaw('coalesce(sum(w.port_base), 0) as loaded')
            ->selectRaw('sum(case when w.status = ? and w.port_base is not null and w.dest_base is not null then 1 else 0 end) as delivered', [$delivered])
            ->selectRaw('coalesce(sum(case when w.status = ? and w.dest_base is not null then w.port_base end), 0) as delivered_port', [$delivered])
            ->selectRaw('coalesce(sum(case when w.status = ? and w.port_base is not null then w.dest_base end), 0) as delivered_dest', [$delivered])
            ->selectRaw('count(b.subject_id) as beyond')
            ->get()->keyBy('carrier_id');

        // Exceptions raised on each carrier's trips of the window, by rule and by whether they are still open.
        $exceptions = [];
        foreach ($this->db->table('anomalies as a')
            ->join('transport_legs as l', 'l.id', '=', 'a.subject_id')
            ->where('a.company_id', $company->id)->where('a.subject_type', 'transport_leg')
            ->whereNotNull('l.carrier_id')->whereNotNull('l.departed_at')
            ->when($from, fn ($q, CarbonImmutable $start) => $q->where('l.departed_at', '>=', $start))
            ->where('l.departed_at', '<', $to)
            ->groupBy('l.carrier_id', 'a.rule', 'a.status')
            ->selectRaw('l.carrier_id, a.rule, a.status, count(distinct a.subject_id) as legs, count(*) as total')
            ->get() as $row) {
            $id = (int) $row->carrier_id;
            $exceptions[$id] ??= ['total' => 0, 'open' => 0, 'byRule' => [], 'overdue' => 0];
            $exceptions[$id]['total'] += (int) $row->total;
            $exceptions[$id]['byRule'][(string) $row->rule] = ($exceptions[$id]['byRule'][(string) $row->rule] ?? 0) + (int) $row->total;
            if (in_array($row->status, [AnomalyStatus::Open->value, AnomalyStatus::Acknowledged->value], true)) {
                $exceptions[$id]['open'] += (int) $row->total;
            }
            if ($row->rule === AnomalyRule::OverdueInTransit->value) {
                $exceptions[$id]['overdue'] += (int) $row->legs;
            }
        }

        [$invoices, $unconverted, $capped] = $withMoney ? $this->invoices($currency, $from, $to) : [[], 0, false];

        $ids = array_values(array_unique([...$trips->keys()->map(fn ($id) => (int) $id)->all(), ...array_keys($invoices)]));
        $names = Counterparty::query()->whereIn('id', $ids)->get(['id', 'ulid', 'name'])->keyBy('id');
        $zero = Money::zero($currency);

        $carriers = [];
        foreach ($ids as $id) {
            $party = $names->get($id);
            if (! $party instanceof Counterparty) {
                continue;
            }
            $row = $trips->get($id);
            $tripCount = (int) ($row->trips ?? 0);
            $deliveredCount = (int) ($row->delivered ?? 0);
            $port = BigDecimal::of((string) ($row->delivered_port ?? '0'));
            $loss = BigDecimal::of((string) ($row->delivered_dest ?? '0'))->minus($port);
            $beyond = (int) ($row->beyond ?? 0);
            $overdue = $exceptions[$id]['overdue'] ?? 0;
            $money = $invoices[$id] ?? ['count' => 0, 'billed' => $zero, 'expected' => $zero, 'overbilled' => 0, 'overbilledAmount' => $zero];

            $lossPct = $port->isPositive() ? $loss->multipliedBy(100)->dividedBy($port, 3, RoundingMode::HalfUp) : null;
            $beyondPct = $deliveredCount > 0 ? BigDecimal::of($beyond * 100)->dividedBy($deliveredCount, 1, RoundingMode::HalfUp) : null;
            $overduePct = $tripCount > 0 ? BigDecimal::of($overdue * 100)->dividedBy($tripCount, 1, RoundingMode::HalfUp) : null;
            $score = $this->score($lossPct, $beyondPct, $overduePct, $money['overbilled']);

            $carriers[] = [
                'id' => $id,
                'ulid' => $party->ulid,
                'name' => $party->name,
                'trips' => $tripCount,
                'delivered' => $deliveredCount,
                'loaded' => Quantity::fromStorage((string) ($row->loaded ?? '0'), Dimension::Mass),
                'deliveredPort' => Quantity::fromStorage((string) $port, Dimension::Mass),
                'loss' => Quantity::fromStorage((string) $loss, Dimension::Mass),
                'lossPct' => $lossPct,
                'beyond' => $beyond,
                'beyondPct' => $beyondPct,
                'overdue' => $overdue,
                'overduePct' => $overduePct,
                'exceptions' => $exceptions[$id]['total'] ?? 0,
                'openExceptions' => $exceptions[$id]['open'] ?? 0,
                'byRule' => $exceptions[$id]['byRule'] ?? [],
                'invoices' => $money['count'],
                'billed' => $money['billed'],
                'expected' => $money['expected'],
                'overbilledInvoices' => $money['overbilled'],
                'overbilledAmount' => $money['overbilledAmount'],
                'score' => $score,
                'grade' => self::grade($score),
            ];
        }

        // Most trips first: the carriers that matter most to the operation lead the card.
        usort($carriers, fn (array $a, array $b): int => [$b['trips'], $a['name']] <=> [$a['trips'], $b['name']]);

        return ['window' => $window, 'from' => $from, 'to' => $to, 'currency' => $currency, 'unconverted' => $unconverted, 'invoicesCapped' => $capped, 'carriers' => $carriers];
    }

    public static function grade(int $score): string
    {
        return match (true) {
            $score >= 85 => 'A',
            $score >= 70 => 'B',
            $score >= 55 => 'C',
            default => 'D',
        };
    }

    private function score(?BigDecimal $lossPct, ?BigDecimal $beyondPct, ?BigDecimal $overduePct, int $overbilled): int
    {
        $penalty = BigDecimal::zero();
        $take = function (?BigDecimal $value, string $factor) use (&$penalty): void {
            if ($value === null || ! $value->isPositive()) {
                return;
            }
            ['points' => $points, 'at' => $at] = self::PENALTIES[$factor];
            $share = BigDecimal::min($value->dividedBy($at, 6, RoundingMode::HalfUp), BigDecimal::one());
            $penalty = $penalty->plus($share->multipliedBy($points));
        };

        // Only a shortage costs points; a carrier delivering more than was weighed out is not penalised here.
        $take($lossPct !== null && $lossPct->isNegative() ? $lossPct->abs() : null, 'loss');
        $take($beyondPct, 'beyond');
        $take($overduePct, 'overdue');
        $take(BigDecimal::of($overbilled), 'overbilled');

        return max(0, BigDecimal::of(100)->minus($penalty)->toScale(0, RoundingMode::HalfUp)->toInt());
    }

    /**
     * Payable invoices from each carrier issued in the window, measured against what their own tariff and the
     * trips actually made say they should be. Amounts in the reporting currency at the rate each was booked at.
     *
     * @return array{0: array<int, array{count: int, billed: Money, expected: Money, overbilled: int, overbilledAmount: Money}>, 1: int, 2: bool}
     */
    private function invoices(string $currency, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $zero = Money::zero($currency);
        $unconverted = 0;
        $result = [];

        $invoices = Invoice::query()->where('direction', InvoiceDirection::Payable)
            ->whereIn('status', [InvoiceStatus::Received, InvoiceStatus::Approved, InvoiceStatus::Paid])
            ->whereHas('lines', fn ($q) => $q->where('category', CostCategory::InlandTransport))
            ->when($from, fn ($q, CarbonImmutable $start) => $q->where('issue_date', '>=', $start->toDateString()))
            ->where('issue_date', '<=', $to->toDateString())
            ->orderByDesc('issue_date')->limit(self::INVOICE_LIMIT + 1)->get();
        $capped = $invoices->count() > self::INVOICE_LIMIT;

        foreach ($invoices->take(self::INVOICE_LIMIT) as $invoice) {
            $id = (int) $invoice->counterparty_id;
            $result[$id] ??= ['count' => 0, 'billed' => $zero, 'expected' => $zero, 'overbilled' => 0, 'overbilledAmount' => $zero];
            $result[$id]['count']++;

            foreach ($this->invoiceCheck->for($invoice)['comparisons'] as $comparison) {
                if ($comparison->category !== CostCategory::InlandTransport) {
                    continue;
                }
                $convert = function (?Money $money) use ($invoice, $currency, &$unconverted): ?Money {
                    if ($money === null) {
                        return null;
                    }
                    $converted = $this->converter->tryConvertBooked($money, $invoice->bookedRate(), $currency, $invoice->issue_date);
                    if ($converted === null) {
                        $unconverted++;
                    }

                    return $converted?->converted;
                };
                $billed = $convert($comparison->billed);
                $expected = $convert($comparison->expected);
                if ($billed !== null) {
                    $result[$id]['billed'] = $result[$id]['billed']->plus($billed);
                }
                if ($expected !== null) {
                    $result[$id]['expected'] = $result[$id]['expected']->plus($expected);
                }
                if ($comparison->isOverbilled()) {
                    $result[$id]['overbilled']++;
                    $variance = $convert($comparison->variance);
                    if ($variance !== null) {
                        $result[$id]['overbilledAmount'] = $result[$id]['overbilledAmount']->plus($variance);
                    }
                }
            }
        }

        return [$result, $unconverted, $capped];
    }
}
