<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Intelligence\Contracts\ProposalSchema;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\Services\ContractTermSchema;
use App\Domain\Intelligence\Services\SofEventSchema;
use App\Models\AiProposalField;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * A person's decision on one proposed value: accept it as read, accept an edited value, or reject it with a
 * reason. The decision is recorded on the field — who, when, and what was actually confirmed — so an extracted
 * term can always be traced to the human who took responsibility for it.
 */
final readonly class DecideProposalField
{
    public function __construct(
        private ContractTermSchema $contractTerms,
        private SofEventSchema $sofEvents,
        private AuditLogger $audit,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws InvalidProposal
     */
    public function accept(User $actor, AiProposalField $field, ?string $edited = null): AiProposalField
    {
        $this->assertOpen($field);
        $value = $this->schema($field)->normalise($field->path, $edited ?? (string) $field->proposed_value);

        return $this->db->transaction(function () use ($actor, $field, $value): AiProposalField {
            $old = ['status' => $field->status->value, 'accepted_value' => $field->accepted_value];
            $field->forceFill([
                'status' => ProposalFieldStatus::Accepted,
                'accepted_value' => $value,
                'rejection_reason' => null,
                'decided_by_user_id' => $actor->id,
                'decided_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record(AuditEvent::AiFieldAccepted, $field, $old,
                ['status' => $field->status->value, 'accepted_value' => $value],
                ['path' => $field->path, 'proposed_value' => $field->proposed_value], actor: $actor);

            return $field;
        });
    }

    /**
     * @throws InvalidProposal
     */
    public function reject(User $actor, AiProposalField $field, ?string $reason = null): AiProposalField
    {
        $this->assertOpen($field);

        return $this->db->transaction(function () use ($actor, $field, $reason): AiProposalField {
            $old = ['status' => $field->status->value];
            $field->forceFill([
                'status' => ProposalFieldStatus::Rejected,
                'accepted_value' => null,
                'rejection_reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
                'decided_by_user_id' => $actor->id,
                'decided_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record(AuditEvent::AiFieldRejected, $field, $old, ['status' => $field->status->value],
                ['path' => $field->path, 'proposed_value' => $field->proposed_value, 'reason' => $field->rejection_reason], actor: $actor);

            return $field;
        });
    }

    /**
     * Whatever the proposal is about decides how a value is checked — a person's edit is checked the same way.
     */
    private function schema(AiProposalField $field): ProposalSchema
    {
        return $field->loadMissing('proposal')->proposal->purpose === AiPurpose::ExtractSof
            ? $this->sofEvents
            : $this->contractTerms;
    }

    /**
     * @throws InvalidProposal
     */
    private function assertOpen(AiProposalField $field): void
    {
        if (! $field->loadMissing('proposal')->proposal->status->isOpen()) {
            throw new InvalidProposal($field->path, 'ai.errors.proposal_closed');
        }
    }
}
