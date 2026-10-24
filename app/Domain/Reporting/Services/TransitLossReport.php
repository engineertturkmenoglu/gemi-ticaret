<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reporting\Enums\ReportWindow;
use App\Domain\Time\Services\TimezoneResolver;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Where cargo is lost between the port weighbridge and the destination: the transit loss of delivered trips
 * by month, by route, by carrier and by commodity, with the trips the anomaly engine found beyond the leg
 * tolerance. Loss is destination net minus port net, so a shortage is negative.
 */
final readonly class TransitLossReport
{
    public function __construct(
        private LegWeighings $legs,
        private TimezoneResolver $timezones,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array{
     *     window: ReportWindow, from: CarbonImmutable|null, to: CarbonImmutable,
     *     total: array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int},
     *     months: list<array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int}>,
     *     routes: list<array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int}>,
     *     carriers: list<array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int}>,
     *     commodities: list<array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int}>,
     * }
     */
    public function for(ReportWindow $window, ?int $commodityId = null, ?int $carrierId = null, ?CarbonImmutable $now = null): array
    {
        $company = $this->tenant->requireCompany();
        $now ??= CarbonImmutable::now('UTC');
        $zone = $this->timezones->forViewer(null, $company);
        [$from, $to] = $window->bounds($now, $zone);

        $base = fn (?CarbonImmutable $start, CarbonImmutable $end): Builder => $this->legs->delivered($company->id, $start, $end)
            ->join('operations as o', 'o.id', '=', 'w.operation_id')
            ->leftJoinSub($this->legs->beyondTolerance($company->id), 'b', 'b.subject_id', '=', 'w.id')
            ->when($commodityId, fn (Builder $q, int $id) => $q->where('o.commodity_id', $id))
            ->when($carrierId, fn (Builder $q, int $id) => $q->where('w.carrier_id', $id));

        $months = [];
        foreach ($window->months($now, $zone) as $month) {
            $months[] = $this->row($month['key'], $month['label'], $this->aggregate($base($month['from'], $month['to']))->first());
        }

        return [
            'window' => $window,
            'from' => $from,
            'to' => $to,
            'total' => $this->row('total', __('reports.loss.total'), $this->aggregate($base($from, $to))->first()),
            'months' => $months,
            'routes' => $this->grouped($base($from, $to)
                ->join('ports as dp', 'dp.id', '=', 'o.discharge_port_id'),
                ['dp.unlocode', 'w.destination'],
                fn (array $r): array => [$r['unlocode'].'|'.$r['destination'], $r['unlocode'].' → '.($r['destination'] ?: __('reports.loss.no_destination'))]),
            'carriers' => $this->grouped($base($from, $to)
                ->leftJoin('counterparties as c', 'c.id', '=', 'w.carrier_id'),
                ['w.carrier_id', 'c.name'],
                fn (array $r): array => [(string) $r['carrier_id'], $r['name'] ?? __('reports.loss.no_carrier')]),
            'commodities' => $this->grouped($base($from, $to)
                ->join('commodities as k', 'k.id', '=', 'o.commodity_id'),
                ['o.commodity_id', 'k.name'],
                fn (array $r): array => [(string) $r['commodity_id'], (string) $r['name']]),
        ];
    }

    private function aggregate(Builder $query): Builder
    {
        return $query->selectRaw('count(*) as trips, coalesce(sum(w.port_base), 0) as port, coalesce(sum(w.dest_base), 0) as dest, count(b.subject_id) as beyond');
    }

    /**
     * @param  list<string>  $columns
     * @param  callable(array<string, string|null>): array{0: string, 1: string}  $label
     * @return list<array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int}>
     */
    private function grouped(Builder $query, array $columns, callable $label): array
    {
        $rows = [];
        foreach ($this->aggregate($query->addSelect($columns))->groupBy($columns)->get() as $record) {
            // Read as text: ids, codes and names.
            $fields = array_map(fn ($value): ?string => $value === null ? null : (string) $value, (array) $record);
            [$key, $name] = $label($fields);
            $rows[] = $this->row($key, $name, $record);
        }

        // Worst loss rate first: the list is read to find where cargo goes missing.
        usort($rows, fn (array $a, array $b): int => ($a['pct'] ?? BigDecimal::zero())->compareTo($b['pct'] ?? BigDecimal::zero()));

        return $rows;
    }

    /**
     * @return array{key: string, label: string, trips: int, port: Quantity, dest: Quantity, loss: Quantity, pct: BigDecimal|null, beyond: int}
     */
    private function row(string $key, string $label, ?object $record): array
    {
        $port = BigDecimal::of((string) ($record->port ?? '0'));
        $dest = BigDecimal::of((string) ($record->dest ?? '0'));
        $loss = $dest->minus($port);

        return [
            'key' => $key,
            'label' => $label,
            'trips' => (int) ($record->trips ?? 0),
            'port' => Quantity::fromStorage((string) $port, Dimension::Mass),
            'dest' => Quantity::fromStorage((string) $dest, Dimension::Mass),
            'loss' => Quantity::fromStorage((string) $loss, Dimension::Mass),
            'pct' => $port->isPositive() ? $loss->multipliedBy(100)->dividedBy($port, 3, RoundingMode::HalfUp) : null,
            'beyond' => (int) ($record->beyond ?? 0),
        ];
    }
}
