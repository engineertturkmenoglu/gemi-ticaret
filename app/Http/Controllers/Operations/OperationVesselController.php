<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations;

use App\Domain\Operation\Actions\AttachVesselToOperation;
use App\Domain\Operation\Actions\DetachVesselFromOperation;
use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Http\Controllers\Controller;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The vessels of one operation. A cargo split over three ships is one operation with three parcels,
 * and every truck is weighed out of one of them.
 */
final class OperationVesselController extends Controller
{
    public function store(Request $request, Operation $operation, AttachVesselToOperation $attach): RedirectResponse
    {
        Gate::authorize('update', $operation);

        $validated = $request->validate([
            'vessel' => ['required', 'ulid'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $vessel = Vessel::query()->where('ulid', $validated['vessel'])->first();
        if (! $vessel instanceof Vessel) {
            return back()->withErrors(['vessel' => __('validation.exists', ['attribute' => __('operations.fields.vessel')])]);
        }

        try {
            $attach($this->actor($request), $operation, $vessel, $validated['notes'] ?? null);
        } catch (InvalidOperation $e) {
            return back()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('operations.show', $operation)
            ->with('status', __('operations.vessels.flash.attached', ['vessel' => $vessel->name]));
    }

    public function destroy(Request $request, Operation $operation, OperationVessel $parcel, DetachVesselFromOperation $detach): RedirectResponse
    {
        Gate::authorize('update', $operation);
        abort_if($parcel->operation_id !== $operation->id, 404);

        $name = $parcel->name();

        try {
            $detach($this->actor($request), $parcel);
        } catch (InvalidOperation $e) {
            return back()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('operations.show', $operation)
            ->with('status', __('operations.vessels.flash.detached', ['vessel' => $name]));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
