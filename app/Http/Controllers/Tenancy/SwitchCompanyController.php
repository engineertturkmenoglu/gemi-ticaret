<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenancy;

use App\Domain\Tenancy\Actions\SwitchCompany;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class SwitchCompanyController extends Controller
{
    public function __invoke(Request $request, string $company, SwitchCompany $switchCompany): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $switched = $switchCompany($user, $company, $request->session());

        return redirect()->route('dashboard')
            ->with('status', __('tenancy.switched', ['company' => $switched->name]));
    }
}
