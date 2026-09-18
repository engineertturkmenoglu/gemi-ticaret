<?php

declare(strict_types=1);

namespace App\Http\Controllers\Intelligence;

use App\Domain\Intelligence\Actions\ApplyContractProposal;
use App\Domain\Intelligence\Actions\ApplySofProposal;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\Services\ExtractSofEvents;
use App\Domain\Intelligence\Services\SofEventSchema;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Http\Controllers\Controller;
use App\Models\AiProposal;
use App\Models\Operation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Propose and confirm statement-of-facts entries. Confirming writes to the timeline through the SOF rules;
 * laytime then recalculates from the timeline, never from the document.
 */
final class SofProposalController extends Controller
{
    public function store(Request $request, Operation $operation, ExtractSofEvents $extract): RedirectResponse
    {
        Gate::authorize('proposeSof', $operation);

        $input = $request->validate(['document' => ['required', 'ulid']]);
        $document = $operation->documents()->where('documents.ulid', $input['document'])->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $proposal = $extract->from($user, $operation, $document);
        } catch (AiUnavailable $failure) {
            return redirect()->route('operations.sof.index', $operation)
                ->withErrors(['ai' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return redirect()->route('sof-proposals.show', $proposal);
    }

    public function show(AiProposal $proposal, SofEventSchema $schema): View
    {
        Gate::authorize('view', $proposal);
        $proposal->loadMissing(['fields.decidedBy', 'subject.loadPort', 'subject.dischargePort', 'document', 'interaction']);
        abort_unless($proposal->subject instanceof Operation, 404);

        $events = [];
        foreach ($proposal->fields as $field) {
            $events[$field->id] = $this->decode($schema, $field->path, $field->accepted_value ?? $field->proposed_value);
        }

        return view('ai.sof-proposal', [
            'proposal' => $proposal,
            'operation' => $proposal->subject,
            'events' => $events,
            'types' => collect($schema->types())->mapWithKeys(fn ($type, string $code) => [$code => $type->label()])->all(),
        ]);
    }

    public function apply(AiProposal $proposal, ApplySofProposal $apply): RedirectResponse
    {
        Gate::authorize('confirmSof', $proposal);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $counts = $apply($user, $proposal);
        } catch (InvalidProposal $e) {
            return back()->withErrors(['ai' => __($e->translationKey)]);
        } catch (InvalidSofEvent $e) {
            // The timeline's own rules refused an entry: nothing is written and the proposal stays open.
            return back()->withErrors(['ai' => __($e->translationKey)]);
        }

        return redirect()->route('operations.sof.index', $proposal->subject)
            ->with('status', __('ai.proposal.sof_applied', $counts));
    }

    public function discard(Request $request, AiProposal $proposal, ApplyContractProposal $apply): RedirectResponse
    {
        Gate::authorize('confirmSof', $proposal);
        $user = Auth::user();
        abort_unless($user !== null, 403);
        $input = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $apply->discard($user, $proposal, $input['reason'] ?? null);
        } catch (InvalidProposal $e) {
            return back()->withErrors(['ai' => __($e->translationKey)]);
        }

        return redirect()->route('operations.sof.index', $proposal->subject)->with('status', __('ai.proposal.discarded'));
    }

    private function decode(SofEventSchema $schema, string $path, ?string $value): ?object
    {
        try {
            return $value === null ? null : $schema->decode($path, $value);
        } catch (InvalidProposal) {
            return null;
        }
    }
}
