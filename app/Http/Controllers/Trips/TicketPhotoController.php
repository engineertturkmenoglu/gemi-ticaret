<?php

declare(strict_types=1);

namespace App\Http\Controllers\Trips;

use App\Domain\Evidence\Actions\AttachTicketPhoto;
use App\Domain\Evidence\Exceptions\PhotoRejected;
use App\Http\Controllers\Controller;
use App\Models\MeasurementEvent;
use App\Models\TransportLeg;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TicketPhotoController extends Controller
{
    public function store(Request $request, MeasurementEvent $measurement, AttachTicketPhoto $attach): RedirectResponse
    {
        $operation = $measurement->loadMissing('leg.operation')->leg?->operation;
        abort_if($operation === null, 404);
        Gate::authorize('capture', [TransportLeg::class, $operation]);

        $request->validate(['photo' => ['required', 'file', 'max:25600']]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $evidence = $attach($actor, $measurement, $request->file('photo'));
        } catch (PhotoRejected $e) {
            return back()->withErrors(['photo' => __($e->translationKey)]);
        }

        return back()->with('status', __('evidence.flash.attached', ['status' => $evidence->status->label()]));
    }
}
