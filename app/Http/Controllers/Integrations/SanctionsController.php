<?php

declare(strict_types=1);

namespace App\Http\Controllers\Integrations;

use App\Domain\Integrations\Actions\ScreenForSanctions;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Http\Controllers\Controller;
use App\Models\Counterparty;
use App\Models\SanctionsScreening;
use App\Models\Vessel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Screen a counterparty or a vessel, and let a person clear a hit with their reason. Nothing here stops a
 * transaction: the record and the exception are what a compliance decision is made from.
 */
final class SanctionsController extends Controller
{
    public function counterparty(Counterparty $counterparty, ScreenForSanctions $screen): RedirectResponse
    {
        return $this->run($counterparty, $screen, route('counterparties.show', $counterparty));
    }

    public function vessel(Vessel $vessel, ScreenForSanctions $screen): RedirectResponse
    {
        return $this->run($vessel, $screen, route('vessels.show', $vessel));
    }

    public function clear(Request $request, SanctionsScreening $screening, ScreenForSanctions $screen): RedirectResponse
    {
        Gate::authorize('clear', $screening);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        if ($screening->outcome !== ScreeningOutcome::Hit) {
            return back()->withErrors(['reason' => __('integrations.screening.not_a_hit')]);
        }

        $input = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $screen->clear($user, $screening, $input['reason']);

        return back()->with('status', __('integrations.screening.cleared'));
    }

    private function run(Counterparty|Vessel $subject, ScreenForSanctions $screen, string $back): RedirectResponse
    {
        Gate::authorize('screen', $subject);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $screening = $screen($subject, $user);
        } catch (IntegrationUnavailable $failure) {
            return redirect($back)->withErrors(['screening' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return redirect($back)->with('status', $screening->outcome === ScreeningOutcome::Clear
            ? __('integrations.screening.clear', ['version' => $screening->list_version])
            : __('integrations.screening.hit', ['count' => $screening->match_count]));
    }
}
