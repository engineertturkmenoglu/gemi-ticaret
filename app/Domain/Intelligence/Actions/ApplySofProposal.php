<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\Services\SofEventSchema;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\AiProposal;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Writes the confirmed statement-of-facts entries onto the operation's timeline, through `RecordSofEvent` —
 * so the SOF rules (chronology, duplicates, closed operations) guard an extracted entry exactly as they guard
 * a typed one, and laytime is recalculated from the timeline afterwards, never from the document.
 *
 * Local times become UTC here, using the port's own zone: the model proposed what the paper says, the system
 * decides what instant that was.
 */
final readonly class ApplySofProposal
{
    public function __construct(
        private SofEventSchema $schema,
        private RecordSofEvent $record,
        private TimezoneResolver $timezones,
        private AuditLogger $audit,
        private ConnectionInterface $db,
    ) {}

    /**
     * @return array{written: int, skipped: int}
     *
     * @throws InvalidProposal|InvalidSofEvent
     */
    public function __invoke(User $actor, AiProposal $proposal): array
    {
        $proposal->loadMissing(['fields', 'subject', 'document']);
        $operation = $proposal->subject;
        if (! $operation instanceof Operation) {
            throw new InvalidProposal('proposal', 'ai.errors.not_an_operation');
        }
        if (! $proposal->status->isOpen()) {
            throw new InvalidProposal('proposal', 'ai.errors.proposal_closed');
        }
        if ($proposal->pendingCount() > 0) {
            throw new InvalidProposal('proposal', 'ai.errors.fields_pending');
        }
        if ($proposal->acceptedCount() === 0) {
            throw new InvalidProposal('proposal', 'ai.errors.nothing_accepted');
        }

        $operation->loadMissing(['loadPort', 'dischargePort']);

        return $this->db->transaction(function () use ($actor, $proposal, $operation): array {
            $written = 0;
            $skipped = 0;

            foreach ($proposal->fields as $field) {
                if ($field->status !== ProposalFieldStatus::Accepted || $field->accepted_value === null) {
                    continue;
                }
                $event = $this->schema->decode($field->path, $field->accepted_value);
                $port = $event->portSide === PortSide::Load ? $operation->loadPort : $operation->dischargePort;
                $zone = $this->timezones->forPortEvent($port->timezone);
                $occurredAt = $event->startsAtUtc($zone);

                // The same entry already on the timeline is not written twice.
                $exists = SofEvent::query()->where('operation_id', $operation->id)
                    ->where('sof_event_type_id', $event->type->id)
                    ->where('port_side', $event->portSide)
                    ->where('occurred_at', $occurredAt)
                    ->exists();
                if ($exists) {
                    $skipped++;

                    continue;
                }

                ($this->record)($actor, $operation, new SofEventData(
                    type: $event->type,
                    portSide: $event->portSide,
                    occurredAt: $occurredAt,
                    endedAt: $event->endsAtUtc($zone),
                    confidence: DataConfidence::AiExtracted,
                    sourceDocument: $proposal->document,
                    remarks: null,
                ));
                $written++;
            }

            $proposal->forceFill([
                'status' => ProposalStatus::Applied,
                'applied_by_user_id' => $actor->id,
                'applied_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record(AuditEvent::AiProposalApplied, $proposal, [], ['written' => $written, 'skipped' => $skipped], [
                'operation' => $operation->reference,
                'confidence' => DataConfidence::AiExtracted->value,
                'document' => $proposal->source_name,
                'prompt_version' => $proposal->prompt_version,
            ], actor: $actor);

            return ['written' => $written, 'skipped' => $skipped];
        });
    }
}
