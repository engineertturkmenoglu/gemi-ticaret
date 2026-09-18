<?php

declare(strict_types=1);

namespace App\Http\Controllers\Intelligence;

use App\Domain\Contract\Exceptions\InvalidContractTerms;
use App\Domain\Intelligence\Actions\ApplyContractProposal;
use App\Domain\Intelligence\Actions\DecideProposalField;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\Services\ContractTermSchema;
use App\Domain\Intelligence\Services\ExtractContractTerms;
use App\Http\Controllers\Controller;
use App\Models\AiProposal;
use App\Models\AiProposalField;
use App\Models\Contract;
use App\Models\Document;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Propose and confirm contract terms read from a document. Nothing on this path writes to a contract except
 * ApplyContractProposal, and that needs every field to have been looked at first.
 */
final class ContractProposalController extends Controller
{
    public function store(Request $request, Contract $contract, ExtractContractTerms $extract): RedirectResponse
    {
        Gate::authorize('propose', $contract);

        $input = $request->validate(['document' => ['required', 'ulid']]);
        $document = $contract->documents()->where('documents.ulid', $input['document'])->firstOrFail();
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $proposal = $extract->from($user, $contract, $document);
        } catch (AiUnavailable $failure) {
            return redirect()->route('contracts.show', $contract)
                ->withErrors(['ai' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return redirect()->route('ai-proposals.show', $proposal);
    }

    public function show(AiProposal $proposal, ContractTermSchema $schema): View
    {
        Gate::authorize('view', $proposal);
        $proposal->loadMissing(['fields.decidedBy', 'subject', 'document', 'interaction', 'author']);
        abort_unless($proposal->subject instanceof Contract, 404);

        return view('ai.proposal', [
            'proposal' => $proposal,
            'contract' => $proposal->subject,
            'schema' => $schema,
        ]);
    }

    public function decide(Request $request, AiProposalField $field, DecideProposalField $decide): RedirectResponse
    {
        $proposal = $field->loadMissing('proposal')->proposal;
        // Which right confirming needs depends on what the proposal writes to.
        Gate::authorize($proposal->purpose === AiPurpose::ExtractSof ? 'confirmSof' : 'confirm', $proposal);

        $user = Auth::user();
        abort_unless($user !== null, 403);
        $input = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'value' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            if ($input['decision'] === 'accept') {
                $decide->accept($user, $field, $input['value'] ?? null);
            } else {
                $decide->reject($user, $field, $input['reason'] ?? null);
            }
        } catch (InvalidProposal $e) {
            return back()->withErrors([$e->field === '' ? 'ai' : $e->field => __($e->translationKey)]);
        }

        return back()->with('status', __('ai.proposal.decided'));
    }

    public function apply(AiProposal $proposal, ApplyContractProposal $apply): RedirectResponse
    {
        Gate::authorize('confirm', $proposal);
        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            $contract = $apply($user, $proposal);
        } catch (InvalidProposal $e) {
            return back()->withErrors(['ai' => __($e->translationKey)]);
        } catch (InvalidContractTerms $e) {
            // The contract's own rules refused the confirmed set — say which rule, and leave the proposal open.
            return back()->withErrors(['ai' => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('contracts.show', $contract)->with('status', __('ai.proposal.applied', [
            'count' => $proposal->acceptedCount(),
        ]));
    }

    public function discard(Request $request, AiProposal $proposal, ApplyContractProposal $apply): RedirectResponse
    {
        Gate::authorize('confirm', $proposal);
        $user = Auth::user();
        abort_unless($user !== null, 403);
        $input = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $apply->discard($user, $proposal, $input['reason'] ?? null);
        } catch (InvalidProposal $e) {
            return back()->withErrors(['ai' => __($e->translationKey)]);
        }

        return redirect()->route('contracts.show', $proposal->subject)->with('status', __('ai.proposal.discarded'));
    }
}
