<?php

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Domain\Finance\Services\CostResponsibility;
use App\Domain\Finance\Services\OperationPnl;
use App\Http\Controllers\Controller;
use App\Models\Cost;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PnlController extends Controller
{
    public function show(Request $request, Operation $operation, OperationPnl $pnl, TenantContext $tenant, CostResponsibility $responsibility): View
    {
        Gate::authorize('view', [Cost::class, $operation]);

        $company = $tenant->requireCompany();
        $input = $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d']]);
        // The report date is a company-local calendar day, read as a date and never as a moment.
        $today = CarbonImmutable::parse(CarbonImmutable::now($company->default_timezone)->toDateString(), 'UTC');
        $asOf = isset($input['as_of']) ? CarbonImmutable::parse($input['as_of'], 'UTC')->startOfDay() : $today;

        return view('finance.pnl', [
            'responsibility' => $responsibility->for($operation),
            'operation' => $operation->loadMissing(['vessel', 'commodity']),
            'pnl' => $pnl->for($operation, $company->reporting_currency, $asOf),
            'asOf' => $asOf,
            'today' => $today->toDateString(),
        ]);
    }
}
