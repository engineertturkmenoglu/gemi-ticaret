<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenancy;

use App\Domain\Tenancy\Actions\SwitchCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenancy\SwitchCompanyRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class SwitchCompanyController extends Controller
{
    public function __invoke(SwitchCompanyRequest $request, SwitchCompany $switchCompany): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // The submitted ULID is only a candidate; SwitchCompany verifies an active membership.
        $switched = $switchCompany($user, $request->string('company')->toString(), $request->session());

        return redirect()->route('dashboard')
            ->with('status', __('tenancy.switched', ['company' => $switched->name]));
    }
}
