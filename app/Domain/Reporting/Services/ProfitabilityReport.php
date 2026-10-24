<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\PnlSection;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Services\InvoiceQuantityResolver;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reporting\Enums\ReportWindow;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * What the finished operations made, read four ways — by commodity, by buyer, by route and by month — and per
 * tonne: the sale price against each block of cost (cargo, freight, port, inland transport, laytime, other).
 *
 * Every operation is read through OperationPnl, the same service its own result screen uses, so no figure here
 * can disagree with it. A line without a rate is listed, never counted as zero; past a cap the operations read
 * are a sample and the report says so. Money is only gathered for a reader who may see it.
 */
final readonly class ProfitabilityReport
{
    /** Finished operations read in one window. */
    public const int LIMIT = 60;

    /** Cost blocks of the per-tonne waterfall, in the order a trader reads them. */
    public const array BLOCKS = ['cargo', 'freight', 'port', 'inland', 'laytime', 'other'];

    public function __construct(
        private ConnectionInterface $db,
        private OperationPnl $pnl,
        private InvoiceQuantityResolver $quantities,
        private TimezoneResolver $timezones,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array{
     *     window: ReportWindow, from: CarbonImmutable|null, to: CarbonImmutable, currency: string, withMoney: bool, capped: bool,
     *     voyages: list<array{operation: Operation, finishedAt: CarbonImmutable, tonnes: BigDecimal|null, revenue: Money|null, cost: Money|null, result: Money|null, margin: BigDecimal|null, blocks: array<string, Money>, unconverted: int}>,
     *     byCommodity: list<array{key: string, label: string, count: int, tonnes: BigDecimal, revenue: Money|null, result: Money|null, margin: BigDecimal|null}>,
     *     byBuyer: list<array{key: string, label: string, count: int, tonnes: BigDecimal, revenue: Money|null, result: Money|null, margin: BigDecimal|null}>,
     *     byRoute: list<array{key: string, label: string, count: int, tonnes: BigDecimal, revenue: Money|null, result: Money|null, margin: BigDecimal|null}>,
     *     byMonth: list<array{key: string, label: string, count: int, tonnes: BigDecimal, revenue: Money|null, result: Money|null, margin: BigDecimal|null}>,
     *     total: array{key: string, label: string, count: int, tonnes: BigDecimal, revenue: Money|null, result: Money|null, margin: BigDecimal|null},
     *     perTonne: array{tonnes: BigDecimal, price: Money|null, blocks: array<string, Money>, result: Money|null}|null,
     *     unconverted: list<array{operation: string, label: string, amount: Money}>
     * }
     */
    public function for(ReportWindow $window, bool $withMoney, ?int $commodityId = null, ?CarbonImmutable $now = null): array
    {
        $company = $this->tenant->requireCompany();
        $currency = $company->reporting_currency;
        $now ??= CarbonImmutable::now('UTC');
        $zone = $this->timezones->forViewer(null, $company);
        [$from, $to] = $window->bounds($now, $zone);

        // When each operation finished: the last time it reached "completed", from the status history.
        $finished = $this->db->table('operation_status_changes')
            ->where('company_id', $company->id)
            ->where('to_status', OperationStatus::Completed->value)
            ->groupBy('operation_id')
            ->selectRaw('operation_id, max(changed_at) as finished_at')
            ->pluck('finished_at', 'operation_id');

        $operations = Operation::query()
            ->whereIn('status', [OperationStatus::Completed, OperationStatus::Reconciled, OperationStatus::Closed])
            ->when($commodityId, fn ($q, int $id) => $q->where('commodity_id', $id))
            ->with(['commodity', 'buyer:id,ulid,name', 'loadPort:id,unlocode', 'dischargePort:id,unlocode', 'vessel:id,name'])
            ->get()
            ->map(fn (Operation $operation): array => [
                'operation' => $operation,
                'finishedAt' => isset($finished[$operation->id]) ? CarbonImmutable::parse((string) $finished[$operation->id], 'UTC') : $operation->status_changed_at,
            ])
            ->filter(fn (array $row): bool => ($from === null || $row['finishedAt']->greaterThanOrEqualTo($from)) && $row['finishedAt']->lessThan($to))
            ->sortByDesc(fn (array $row): int => $row['finishedAt']->getTimestamp())
            ->values();

        $capped = $operations->count() > self::LIMIT;
        $voyages = [];
        $unconverted = [];

        foreach ($operations->take(self::LIMIT) as ['operation' => $operation, 'finishedAt' => $finishedAt]) {
            $basis = $this->quantities->for($operation, InvoiceStage::Final);
            $tonnes = $basis !== null && $basis['quantity']->dimension === Dimension::Mass
                ? $basis['quantity']->in(UnitOfMeasure::MetricTonne, 3, RoundingMode::HalfUp)
                : null;

            $voyage = ['operation' => $operation, 'finishedAt' => $finishedAt, 'tonnes' => $tonnes, 'revenue' => null, 'cost' => null, 'result' => null, 'margin' => null, 'blocks' => [], 'unconverted' => 0];

            if ($withMoney) {
                $pnl = $this->pnl->for($operation, $currency, $now);
                $blocks = array_fill_keys(self::BLOCKS, Money::zero($currency));
                foreach ($pnl->lines as $line) {
                    if ($line->section === PnlSection::Revenue || $line->category === null) {
                        continue;
                    }
                    if ($line->historical === null) {
                        $unconverted[] = ['operation' => $operation->reference, 'label' => $line->label, 'amount' => $line->original];

                        continue;
                    }
                    $amount = $line->section === PnlSection::Credit ? $line->historical->converted->negated() : $line->historical->converted;
                    $block = self::block($line->category);
                    $blocks[$block] = $blocks[$block]->plus($amount);
                }
                foreach ($pnl->section('revenue') as $line) {
                    if ($line->historical === null) {
                        $unconverted[] = ['operation' => $operation->reference, 'label' => $line->label, 'amount' => $line->original];
                    }
                }

                $voyage = [...$voyage,
                    'revenue' => $pnl->revenue,
                    'cost' => $pnl->cost->minus($pnl->credit),
                    'result' => $pnl->result,
                    'margin' => $pnl->marginPct,
                    'blocks' => $blocks,
                    'unconverted' => count($pnl->unconverted),
                ];
            }

            $voyages[] = $voyage;
        }

        $group = function (callable $key) use ($voyages, $currency, $withMoney): array {
            $groups = [];
            foreach ($voyages as $voyage) {
                [$id, $label] = $key($voyage);
                $groups[$id] ??= ['key' => $id, 'label' => $label, 'voyages' => []];
                $groups[$id]['voyages'][] = $voyage;
            }
            $rows = array_map(fn (array $g): array => $this->sum($g['key'], $g['label'], $g['voyages'], $currency, $withMoney), array_values($groups));
            usort($rows, fn (array $a, array $b): int => $withMoney
                ? ($b['result'] !== null ? $b['result']->amount : BigDecimal::zero())->compareTo($a['result'] !== null ? $a['result']->amount : BigDecimal::zero())
                : $b['tonnes']->compareTo($a['tonnes']));

            return $rows;
        };

        $byMonth = [];
        foreach ($window->months($now, $zone) as $month) {
            $inMonth = array_values(array_filter($voyages, fn (array $v): bool => $v['finishedAt']->greaterThanOrEqualTo($month['from']) && $v['finishedAt']->lessThan($month['to'])));
            $byMonth[] = $this->sum($month['key'], $month['label'], $inMonth, $currency, $withMoney);
        }

        return [
            'window' => $window,
            'from' => $from,
            'to' => $to,
            'currency' => $currency,
            'withMoney' => $withMoney,
            'capped' => $capped,
            'voyages' => $voyages,
            'byCommodity' => $group(fn (array $v): array => [(string) $v['operation']->commodity_id, $v['operation']->commodity->name]),
            'byBuyer' => $group(fn (array $v): array => [(string) ($v['operation']->buyer_id ?? 0), $v['operation']->buyer->name ?? __('reports.profit.no_buyer')]),
            'byRoute' => $group(fn (array $v): array => [
                $v['operation']->load_port_id.'-'.$v['operation']->discharge_port_id,
                ($v['operation']->loadPort->unlocode ?? '—').' → '.($v['operation']->dischargePort->unlocode ?? '—'),
            ]),
            'byMonth' => $byMonth,
            'total' => $this->sum('total', __('reports.profit.total'), $voyages, $currency, $withMoney),
            'perTonne' => $withMoney ? $this->perTonne($voyages, $currency) : null,
            'unconverted' => array_slice($unconverted, 0, 25),
        ];
    }

    /**
     * Which block of the waterfall a cost category belongs to. Credits land in their block as negatives.
     */
    public static function block(CostCategory $category): string
    {
        return match ($category) {
            CostCategory::Cargo => 'cargo',
            CostCategory::Freight, CostCategory::Deadfreight => 'freight',
            CostCategory::PortCharges, CostCategory::Stevedoring, CostCategory::Agency, CostCategory::Survey, CostCategory::Customs, CostCategory::Storage => 'port',
            CostCategory::InlandTransport => 'inland',
            CostCategory::Demurrage, CostCategory::Despatch, CostCategory::DemurrageReceivable, CostCategory::DespatchPayable => 'laytime',
            default => 'other',
        };
    }

    /**
     * @param  list<array{operation: Operation, finishedAt: CarbonImmutable, tonnes: BigDecimal|null, revenue: Money|null, cost: Money|null, result: Money|null, margin: BigDecimal|null, blocks: array<string, Money>, unconverted: int}>  $voyages
     * @return array{key: string, label: string, count: int, tonnes: BigDecimal, revenue: Money|null, result: Money|null, margin: BigDecimal|null}
     */
    private function sum(string $key, string $label, array $voyages, string $currency, bool $withMoney): array
    {
        $tonnes = BigDecimal::zero();
        $revenue = $result = Money::zero($currency);
        foreach ($voyages as $voyage) {
            $tonnes = $tonnes->plus($voyage['tonnes'] ?? BigDecimal::zero());
            $revenue = $revenue->plus($voyage['revenue'] ?? Money::zero($currency));
            $result = $result->plus($voyage['result'] ?? Money::zero($currency));
        }

        return [
            'key' => $key,
            'label' => $label,
            'count' => count($voyages),
            'tonnes' => $tonnes,
            'revenue' => $withMoney ? $revenue : null,
            'result' => $withMoney ? $result : null,
            'margin' => $withMoney && ! $revenue->isZero() ? $result->amount->multipliedBy(100)->dividedBy($revenue->amount, 2, RoundingMode::HalfUp) : null,
        ];
    }

    /**
     * Sale price and each cost block per tonne, over the voyages whose invoiced quantity is known.
     *
     * @param  list<array{operation: Operation, finishedAt: CarbonImmutable, tonnes: BigDecimal|null, revenue: Money|null, cost: Money|null, result: Money|null, margin: BigDecimal|null, blocks: array<string, Money>, unconverted: int}>  $voyages
     * @return array{tonnes: BigDecimal, price: Money|null, blocks: array<string, Money>, result: Money|null}|null
     */
    private function perTonne(array $voyages, string $currency): ?array
    {
        $tonnes = BigDecimal::zero();
        $revenue = $result = Money::zero($currency);
        $blocks = array_fill_keys(self::BLOCKS, Money::zero($currency));
        foreach ($voyages as $voyage) {
            if ($voyage['tonnes'] === null || ! $voyage['tonnes']->isPositive() || $voyage['revenue'] === null || $voyage['result'] === null) {
                continue;
            }
            $tonnes = $tonnes->plus($voyage['tonnes']);
            $revenue = $revenue->plus($voyage['revenue']);
            $result = $result->plus($voyage['result']);
            foreach ($voyage['blocks'] as $block => $amount) {
                $blocks[$block] = $blocks[$block]->plus($amount);
            }
        }
        if (! $tonnes->isPositive()) {
            return null;
        }

        $per = fn (Money $money): Money => Money::of($money->amount->dividedBy($tonnes, Money::SCALE, RoundingMode::HalfUp), $currency);

        return [
            'tonnes' => $tonnes,
            'price' => $per($revenue),
            'blocks' => array_map($per, $blocks),
            'result' => $per($result),
        ];
    }
}
