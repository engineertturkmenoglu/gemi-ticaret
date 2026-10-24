<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Operation\Services\OperationAttention;
use App\Domain\Reporting\Enums\ReportingPeriod;
use App\Domain\Reporting\Services\CompanyPulseReport;
use App\Domain\Reporting\Services\OperationBoardReport;
use App\Domain\Reporting\Services\PortfolioReport;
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
        OperationBoardReport $board,
        PortfolioReport $portfolio,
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
            // The ships under way and waiting, read through each operation's own progress service.
            'board' => $canSeeOperations ? $board->rows() : [],
            // Risk and money in one roll-up — the same figures the executive view shows; the page itself
            // leaves out every amount for a reader who may not see money.
            'portfolio' => $canSeeOperations ? $portfolio->summary() : null,
            'canSeeMoney' => $canSeeMoney,
            // Exception-first: the count of operations that need someone, not of those that are fine.
            'operationsAttention' => $canSeeOperations ? $attention->scope(Operation::query()->open())->count() : null,
            'openOperations' => $canSeeOperations ? Operation::query()->open()->count() : null,
        ]);
    }

    /**
     * The twelve-month series as bars: a height in per cent of the tallest month, and the figures a
     * tooltip states. Scaling happens here so the page only draws what it is given.
     *
     * A month's result, when there is one, is scaled against the largest gain or loss of the year so a
     * loss draws below the line as far as a gain of the same size draws above it.
     *
     * @return list<array{label: string, height: int, completed: int, delivered: string, trips: int, result: ?string, resultHeight: int, loss: bool}>
     */
    private function chart(CompanyPulse $pulse, QuantityFormatter $quantities): array
    {
        $peak = $pulse->peakDelivered();
        $peakResult = $pulse->peakResult();
        $bars = [];

        foreach ($pulse->series as $month) {
            $height = $peak->base->isPositive()
                ? (int) $month['delivered']->base->multipliedBy(100)->dividedBy($peak->base, 0, RoundingMode::HalfUp)->toInt()
                : 0;

            $result = $month['result'];
            $resultHeight = $result !== null && $peakResult !== null && ! $result->amount->isZero()
                ? max(4, (int) $result->amount->abs()->multipliedBy(100)->dividedBy($peakResult, 0, RoundingMode::HalfUp)->toInt())
                : 0;

            $bars[] = [
                'label' => $month['label'],
                'height' => max($height, $month['delivered']->base->isPositive() ? 4 : 0),
                'completed' => $month['completed'],
                'delivered' => $quantities->format($month['delivered'], scale: 0),
                'trips' => $month['trips'],
                'result' => $result !== null && ! $result->amount->isZero() ? $result->format() : null,
                'resultHeight' => $resultHeight,
                'loss' => $result !== null && $result->amount->isNegative(),
            ];
        }

        return $bars;
    }
}
