<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;

final class DashboardController extends Controller
{
    public function __invoke(TenantContext $tenant): View
    {
        return view('dashboard', ['company' => $tenant->requireCompany()]);
    }
}
