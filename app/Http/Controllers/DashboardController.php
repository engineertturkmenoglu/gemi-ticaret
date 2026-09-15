<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Operation\Services\OperationAttention;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant, OperationAttention $attention): View
    {
        /** @var User $user */
        $user = $request->user();
        $canSeeOperations = $user->can(Permission::OperationsView->value);

        return view('dashboard', [
            'company' => $tenant->requireCompany(),
            'user' => $user,
            // Exception-first: the count of operations that need someone, not of those that are fine.
            'operationsAttention' => $canSeeOperations ? $attention->scope(Operation::query()->open())->count() : null,
            'openOperations' => $canSeeOperations ? Operation::query()->open()->count() : null,
        ]);
    }
}
