<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Domain\Cargo\Actions\SaveToleranceProfile;
use App\Domain\Cargo\Exceptions\InvalidCargoDefinition;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ToleranceProfileRequest;
use App\Models\Commodity;
use App\Models\ToleranceProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class ToleranceProfileController extends Controller
{
    public function store(ToleranceProfileRequest $request, Commodity $commodity, SaveToleranceProfile $save): RedirectResponse
    {
        try {
            $save($request->toData());
        } catch (InvalidCargoDefinition $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('commodities.show', $commodity)->with('status', __('cargo.flash.profile_saved'));
    }

    public function destroy(ToleranceProfile $profile): RedirectResponse
    {
        $commodity = $profile->loadMissing('commodity')->commodity;
        abort_if($commodity === null, 404);
        Gate::authorize('manageTolerances', $commodity);

        $profile->delete();

        return redirect()->route('commodities.show', $commodity)->with('status', __('cargo.flash.profile_deleted'));
    }
}
