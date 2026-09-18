<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Operation\Services\OperationAttention;
use App\Domain\Reporting\Enums\ReportingPeriod;
use App\Domain\Reporting\Services\CompanyPulseReport;
use App\Domain\Reporting\ValueObjects\CompanyPulse;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        TenantContext $tenant,
        OperationAttention $attention,
        CompanyPulseReport $pulseReport,
        QuantityFormatter $quantities,
    ): View {
        /** @var User $user */
        $user = $request->user();
        $canSeeOperations = $user->can(Permission::OperationsView->value);
        $canSeeMoney = $user->can(Permission::FinanceView->value);

        $period = ReportingPeriod::tryFrom($request->string('period')->toString()) ?? ReportingPeriod::Month;
        $pulse = $canSeeOperations || $canSeeMoney ? $pulseReport->for($period, $canSeeMoney) : null;

        return view('dashboard', [
            'company' => $tenant->requireCompany(),
            'user' => $user,
            'period' => $period,
            'periods' => ReportingPeriod::options(),
            'pulse' => $pulse,
            'chart' => $pulse instanceof CompanyPulse ? $this->chart($pulse, $quantities) : [],
            // Exception-first: the count of operations that need someone, not of those that are fine.
            'operationsAttention' => $canSeeOperations ? $attention->scope(Operation::query()->open())->count() : null,
            'openOperations' => $canSeeOperations ? Operation::query()->open()->count() : null,
        ]);
    }

    /**
     * The twelve-month series as bars: a height in per cent of the tallest month, and the figures a
     * tooltip states. Scaling happens here so the page only draws what it is given.
     *
     * @return list<array{label: string, height: int, completed: int, delivered: string}>
     */
    private function chart(CompanyPulse $pulse, QuantityFormatter $quantities): array
    {
        $peak = $pulse->peakDelivered();
        $bars = [];

        foreach ($pulse->series as $month) {
            $height = $peak->base->isPositive()
                ? (int) $month['delivered']->base->multipliedBy(100)->dividedBy($peak->base, 0, RoundingMode::HalfUp)->toInt()
                : 0;

            $bars[] = [
                'label' => $month['label'],
                'height' => max($height, $month['delivered']->base->isPositive() ? 4 : 0),
                'completed' => $month['completed'],
                'delivered' => $quantities->format($month['delivered'], scale: 0),
            ];
        }

        return $bars;
    }
}
