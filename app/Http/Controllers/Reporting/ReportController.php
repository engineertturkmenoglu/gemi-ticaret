<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reporting;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Reporting\Enums\ReportWindow;
use App\Domain\Reporting\Services\CarrierScorecardReport;
use App\Domain\Reporting\Services\DemurrageClaimsReport;
use App\Domain\Reporting\Services\ProfitabilityReport;
use App\Domain\Reporting\Services\TransitLossReport;
use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\User;
use App\Support\Export\CsvStream;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The analysis reports: each figure comes from a Reporting service; this controller only reads the filters,
 * checks who may see what and hands the result to a view or a CSV.
 */
final class ReportController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewReports');

        return view('reports.index', ['canSeeMoney' => $this->canSeeMoney($request)]);
    }

    public function profitability(Request $request, ProfitabilityReport $report): View
    {
        Gate::authorize('viewReports');
        $filters = $this->filters($request);

        return view('reports.profitability', [
            ...$this->common($request, $filters),
            'report' => $report->for($filters['window'], $this->canSeeMoney($request), $filters['commodityId']),
        ]);
    }

    public function profitabilityExport(Request $request, ProfitabilityReport $report, CsvStream $csv): StreamedResponse
    {
        Gate::authorize('exportReports');
        $filters = $this->filters($request);
        $money = $this->canSeeMoney($request);
        $result = $report->for($filters['window'], $money, $filters['commodityId']);

        $headers = [__('reports.columns.operation'), __('reports.columns.vessel'), __('reports.columns.commodity'), __('reports.columns.buyer'),
            __('reports.columns.route'), __('reports.columns.finished'), __('reports.columns.tonnes')];
        if ($money) {
            $headers = [...$headers, __('reports.columns.currency'), __('reports.columns.revenue'), __('reports.columns.cost'), __('reports.columns.result'), __('reports.columns.margin')];
        }

        return $csv->download('profitability-'.now()->format('Y-m-d').'.csv', $headers, function (callable $write) use ($result, $money): void {
            foreach ($result['voyages'] as $voyage) {
                $operation = $voyage['operation'];
                $row = [
                    $operation->reference, (string) $operation->vessel?->name, $operation->commodity->name, (string) $operation->buyer?->name,
                    ($operation->loadPort->unlocode ?? '').' → '.($operation->dischargePort->unlocode ?? ''),
                    $voyage['finishedAt']->toDateString(), (string) $voyage['tonnes'],
                ];
                if ($money) {
                    $row = [...$row, $result['currency'], (string) $voyage['revenue']?->toStorage(), (string) $voyage['cost']?->toStorage(),
                        (string) $voyage['result']?->toStorage(), (string) $voyage['margin']];
                }
                $write($row);
            }
        });
    }

    public function carriers(Request $request, CarrierScorecardReport $report): View
    {
        Gate::authorize('viewReports');
        $filters = $this->filters($request);

        return view('reports.carriers', [
            ...$this->common($request, $filters),
            'report' => $report->for($filters['window'], $this->canSeeMoney($request)),
            'penalties' => CarrierScorecardReport::PENALTIES,
        ]);
    }

    public function carriersExport(Request $request, CarrierScorecardReport $report, CsvStream $csv): StreamedResponse
    {
        Gate::authorize('exportReports');
        $filters = $this->filters($request);
        $money = $this->canSeeMoney($request);
        $result = $report->for($filters['window'], $money);

        $headers = [__('reports.columns.carrier'), __('reports.columns.trips'), __('reports.columns.delivered'), __('reports.columns.loaded_kg'),
            __('reports.columns.loss_kg'), __('reports.columns.loss_pct'), __('reports.columns.beyond'), __('reports.columns.overdue'),
            __('reports.columns.exceptions'), __('reports.columns.open_exceptions'), __('reports.columns.score'), __('reports.columns.grade')];
        if ($money) {
            $headers = [...$headers, __('reports.columns.currency'), __('reports.columns.billed'), __('reports.columns.expected'),
                __('reports.columns.overbilled_invoices'), __('reports.columns.overbilled_amount')];
        }

        return $csv->download('carrier-scorecard-'.now()->format('Y-m-d').'.csv', $headers, function (callable $write) use ($result, $money): void {
            foreach ($result['carriers'] as $carrier) {
                $row = [
                    $carrier['name'], (string) $carrier['trips'], (string) $carrier['delivered'], $carrier['loaded']->toStorage(),
                    $carrier['loss']->toStorage(), (string) $carrier['lossPct'], (string) $carrier['beyond'], (string) $carrier['overdue'],
                    (string) $carrier['exceptions'], (string) $carrier['openExceptions'], (string) $carrier['score'], $carrier['grade'],
                ];
                if ($money) {
                    $row = [...$row, $result['currency'], $carrier['billed']->toStorage(), $carrier['expected']->toStorage(),
                        (string) $carrier['overbilledInvoices'], $carrier['overbilledAmount']->toStorage()];
                }
                $write($row);
            }
        });
    }

    public function demurrage(Request $request, DemurrageClaimsReport $report): View
    {
        Gate::authorize('viewReports');
        $filters = $this->filters($request);

        return view('reports.demurrage', [
            ...$this->common($request, $filters),
            'report' => $report->for($filters['window'], $this->canSeeMoney($request)),
        ]);
    }

    public function demurrageExport(Request $request, DemurrageClaimsReport $report, CsvStream $csv): StreamedResponse
    {
        Gate::authorize('exportReports');
        $filters = $this->filters($request);
        $money = $this->canSeeMoney($request);
        $result = $report->for($filters['window'], $money);

        $headers = [__('reports.columns.operation'), __('reports.columns.vessel'), __('reports.columns.port'), __('reports.columns.side'),
            __('reports.columns.direction'), __('reports.columns.ended'), __('reports.columns.demurrage_hours'), __('reports.columns.despatch_hours')];
        if ($money) {
            $headers = [...$headers, __('reports.columns.currency'), __('reports.columns.demurrage'), __('reports.columns.despatch')];
        }

        return $csv->download('demurrage-'.now()->format('Y-m-d').'.csv', $headers, function (callable $write) use ($result, $money): void {
            foreach ($result['calls'] as $call) {
                $calculation = $call['calculation'];
                $row = [
                    $calculation->operation->reference, (string) $calculation->operation->vessel?->name, $call['port'],
                    __('sof.port_sides.'.$calculation->port_side->value),
                    __($call['weReceive'] ? 'reports.demurrage.we_receive' : 'reports.demurrage.we_pay'),
                    $calculation->ended_at->toDateString(),
                    DemurrageClaimsReport::hours($call['demurrageMinutes']), DemurrageClaimsReport::hours($call['despatchMinutes']),
                ];
                if ($money) {
                    $row = [...$row, $result['currency'], (string) $call['demurrage']?->toStorage(), (string) $call['despatch']?->toStorage()];
                }
                $write($row);
            }
        });
    }

    public function transitLoss(Request $request, TransitLossReport $report): View
    {
        Gate::authorize('viewReports');
        $filters = $this->filters($request);

        return view('reports.transit-loss', [
            ...$this->common($request, $filters),
            'report' => $report->for($filters['window'], $filters['commodityId'], $filters['carrierId']),
            'carrierOptions' => Counterparty::query()->ofType(CounterpartyType::Carrier)->orderBy('name')->limit(300)->pluck('name', 'ulid')->all(),
        ]);
    }

    public function transitLossExport(Request $request, TransitLossReport $report, CsvStream $csv): StreamedResponse
    {
        Gate::authorize('exportReports');
        $filters = $this->filters($request);
        $result = $report->for($filters['window'], $filters['commodityId'], $filters['carrierId']);

        return $csv->download('transit-loss-'.now()->format('Y-m-d').'.csv', [
            __('reports.columns.group'), __('reports.columns.name'), __('reports.columns.trips'), __('reports.columns.port_kg'),
            __('reports.columns.dest_kg'), __('reports.columns.loss_kg'), __('reports.columns.loss_pct'), __('reports.columns.beyond'),
        ], function (callable $write) use ($result): void {
            foreach (['months', 'routes', 'carriers', 'commodities'] as $group) {
                foreach ($result[$group] as $row) {
                    $write([__('reports.loss.groups.'.$group), $row['label'], (string) $row['trips'], $row['port']->toStorage(),
                        $row['dest']->toStorage(), $row['loss']->toStorage(), (string) $row['pct'], (string) $row['beyond']]);
                }
            }
        });
    }

    /**
     * @return array{window: ReportWindow, commodityId: int|null, carrierId: int|null, commodity: string|null, carrier: string|null}
     */
    private function filters(Request $request): array
    {
        $input = $request->validate([
            'window' => ['nullable', Rule::enum(ReportWindow::class)],
            'commodity' => ['nullable', 'ulid'],
            'carrier' => ['nullable', 'ulid'],
        ]);
        $commodity = $input['commodity'] ?? null;
        $carrier = $input['carrier'] ?? null;

        return [
            'window' => ReportWindow::tryFrom((string) ($input['window'] ?? '')) ?? ReportWindow::TwelveMonths,
            // A filter the tenant cannot see resolves to nothing, never to another company's record.
            'commodityId' => $commodity !== null ? ((int) Commodity::query()->where('ulid', $commodity)->value('id') ?: -1) : null,
            'carrierId' => $carrier !== null ? ((int) Counterparty::query()->where('ulid', $carrier)->value('id') ?: -1) : null,
            'commodity' => $commodity,
            'carrier' => $carrier,
        ];
    }

    /**
     * @param  array{window: ReportWindow, commodityId: int|null, carrierId: int|null, commodity: string|null, carrier: string|null}  $filters
     * @return array<string, mixed>
     */
    private function common(Request $request, array $filters): array
    {
        /** @var User $user */
        $user = $request->user();

        return [
            'filters' => $filters,
            'windows' => ReportWindow::options(),
            'commodityOptions' => Commodity::query()->active()->orderBy('name')->pluck('name', 'ulid')->all(),
            'canSeeMoney' => $this->canSeeMoney($request),
            'canExport' => $user->can('exportReports'),
            'query' => array_filter(['window' => $filters['window']->value, 'commodity' => $filters['commodity'], 'carrier' => $filters['carrier']]),
        ];
    }

    private function canSeeMoney(Request $request): bool
    {
        return (bool) $request->user()?->can(Permission::FinanceView->value);
    }
}
