<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Domain\Integrations\Actions\RefreshVesselPosition;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Http\Controllers\Controller;
use App\Models\Vessel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

final class VesselPositionController extends Controller
{
    public function refresh(Vessel $vessel, RefreshVesselPosition $refresh): RedirectResponse
    {
        Gate::authorize('screen', $vessel);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $position = $refresh($vessel, $user);
        } catch (IntegrationUnavailable $failure) {
            return back()->withErrors(['position' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', $position === null
            ? __('integrations.position.none')
            : __('integrations.position.fetched', ['age' => $position->ageMinutes()]));
    }
}
