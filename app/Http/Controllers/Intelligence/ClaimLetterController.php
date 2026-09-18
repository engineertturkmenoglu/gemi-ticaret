<?php

declare(strict_types=1);

namespace App\Http\Controllers\Intelligence;

use App\Domain\Cases\Actions\AddCaseNote;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Services\DraftClaimLetter;
use App\Http\Controllers\Controller;
use App\Models\CaseFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Draft a claim letter, then let a person send their own edited text. The draft is never correspondence on its
 * own: saving it records the human's text as an outgoing case note.
 */
final class ClaimLetterController extends Controller
{
    public function draft(Request $request, CaseFile $case, DraftClaimLetter $letters): RedirectResponse
    {
        Gate::authorize('draftLetter', $case);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $letters->draft($user, $case, app()->getLocale(), useStored: ! $request->boolean('refresh'));
        } catch (AiUnavailable $failure) {
            return back()->withErrors(['ai' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', __('ai.letter.drafted'));
    }

    /**
     * The text that leaves the building is the one a person saved, never the model's.
     */
    public function send(Request $request, CaseFile $case, AddCaseNote $add, CaseCalendar $calendar): RedirectResponse
    {
        Gate::authorize('manage', $case);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $input = $request->validate([
            'body' => ['required', 'string', 'min:20', 'max:10000'],
            'external_reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $add($user, $case, CaseNoteKind::Correspondence, $input['body'], $calendar->today(), 'out', $input['external_reference'] ?? null);
        } catch (InvalidCase $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return back()->with('status', __('ai.letter.saved'));
    }
}
