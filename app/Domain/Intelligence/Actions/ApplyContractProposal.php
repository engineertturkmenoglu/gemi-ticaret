<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\Services\ContractTermSchema;
use App\Models\AiProposal;
use App\Models\Contract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Writes the accepted fields of a proposal onto the contract — through `SaveContract`, so every rule and every
 * audit entry that guards a hand-typed change guards this one too. Pending fields block the write: a proposal
 * is applied when someone has looked at all of it, not when they got bored halfway.
 */
final readonly class ApplyContractProposal
{
    public function __construct(
        private ContractTermSchema $schema,
        private SaveContract $save,
        private AuditLogger $audit,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws InvalidProposal
     */
    public function __invoke(User $actor, AiProposal $proposal): Contract
    {
        $proposal->loadMissing(['fields', 'subject']);
        $contract = $proposal->subject;
        if (! $contract instanceof Contract) {
            throw new InvalidProposal('proposal', 'ai.errors.not_a_contract');
        }
        if (! $proposal->status->isOpen()) {
            throw new InvalidProposal('proposal', 'ai.errors.proposal_closed');
        }
        if ($proposal->pendingCount() > 0) {
            throw new InvalidProposal('proposal', 'ai.errors.fields_pending');
        }

        $accepted = [];
        foreach ($proposal->fields as $field) {
            if ($field->status === ProposalFieldStatus::Accepted && $field->accepted_value !== null) {
                $accepted[$field->path] = $field->accepted_value;
            }
        }
        if ($accepted === []) {
            throw new InvalidProposal('proposal', 'ai.errors.nothing_accepted');
        }

        return $this->db->transaction(function () use ($actor, $proposal, $contract, $accepted): Contract {
            $before = [];
            foreach (array_keys($accepted) as $path) {
                $before[$path] = $this->schema->current($contract, $path);
            }

            // The same Action a person's own edit goes through: same validation, same audit trail.
            $saved = ($this->save)($this->schema->apply($contract, $accepted), $contract);

            $proposal->forceFill([
                'status' => ProposalStatus::Applied,
                'applied_by_user_id' => $actor->id,
                'applied_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record(AuditEvent::AiProposalApplied, $proposal, $before, $accepted, [
                'contract' => $contract->reference,
                'confidence' => 'ai_extracted',
                'document' => $proposal->source_name,
                'prompt_version' => $proposal->prompt_version,
            ], actor: $actor);

            return $saved;
        });
    }

    /**
     * @throws InvalidProposal
     */
    public function discard(User $actor, AiProposal $proposal, ?string $reason = null): AiProposal
    {
        if (! $proposal->status->isOpen()) {
            throw new InvalidProposal('proposal', 'ai.errors.proposal_closed');
        }

        return $this->db->transaction(function () use ($actor, $proposal, $reason): AiProposal {
            $proposal->forceFill(['status' => ProposalStatus::Discarded])->save();
            $this->audit->record(AuditEvent::AiProposalDiscarded, $proposal, [], [], [
                'source' => $proposal->source_name,
            ], reason: $reason, actor: $actor);

            return $proposal;
        });
    }
}
