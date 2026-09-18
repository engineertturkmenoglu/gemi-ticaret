<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\DTOs\AiAttachment;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\ValueObjects\ProposedSofEvent;
use App\Models\AiProposal;
use App\Models\AiProposalField;
use App\Models\Document;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Factory as Filesystem;
use Illuminate\Database\ConnectionInterface;

/**
 * Reads a statement of facts and proposes its timeline, entry by entry, for a person to confirm. Times stay in
 * the **port's local time as the document writes them**: the model is never asked to do timezone arithmetic,
 * and the conversion to UTC happens when someone confirms the entry (ADR-055).
 *
 * An entry survives only if its event type is one this company records, its times parse, a period has both
 * ends, and it quotes the line it was read from.
 */
final readonly class ExtractSofEvents
{
    public const string PROMPT_VERSION = 'sof-events@1';

    private const int MAX_EVENTS = 80;

    private const string SYSTEM = <<<'PROMPT'
        You read a ship's statement of facts (SOF) and turn it into a timeline for a human to confirm. You never
        decide anything and you never compute laytime.

        Return JSON only, with this exact shape and nothing else:
        {"events":[{"type":"<code>","port_side":"load|discharge","start":"YYYY-MM-DD HH:MM","end":"YYYY-MM-DD HH:MM or null","quote":"<the exact line from the document, at most 200 characters>"}]}

        Allowed event codes — %s

        Rules:
        - Times exactly as the document writes them, in the port's own local time. Never convert to UTC, never
          shift for a time zone, never invent a date for a line that only gives a time: if the date is not
          determinable from the document, leave the entry out.
        - `end` only for the period events listed above, and it must be after `start`. Point-in-time events have
          `end` as null.
        - `port_side` is where the event happened: the loading port or the discharge port. Use the document's own
          heading; if it is genuinely unclear, leave the entry out.
        - Every entry must quote the line it came from, copied verbatim. Never merge two lines into one entry,
          never split one line into two, and never add an event the document does not record.
        - Keep the document's order. If the document is unreadable or is not a statement of facts, return
          {"events":[]}.
        PROMPT;

    public function __construct(
        private SofEventSchema $schema,
        private AiGateway $gateway,
        private Filesystem $filesystem,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function from(User $actor, Operation $operation, Document $document): AiProposal
    {
        $attachment = $this->attachment($document);

        $answer = $this->gateway->ask($actor, new AiPrompt(
            purpose: AiPurpose::ExtractSof,
            version: self::PROMPT_VERSION,
            system: sprintf(self::SYSTEM, $this->schema->hint()),
            user: 'Read the attached statement of facts and propose its timeline. JSON only.',
            maxTokens: 4000,
            attachment: $attachment,
            subject: $operation,
        ));

        $events = $this->parse($answer->text);
        if ($events === []) {
            throw new AiUnavailable('ai.proposal.no_events');
        }

        return $this->db->transaction(function () use ($actor, $operation, $document, $answer, $events): AiProposal {
            $proposal = new AiProposal;
            $proposal->forceFill([
                'company_id' => $operation->company_id,
                'purpose' => AiPurpose::ExtractSof,
                'status' => ProposalStatus::Pending,
                'subject_type' => $operation->getMorphClass(),
                'subject_id' => $operation->id,
                'document_id' => $document->id,
                'source_name' => $document->title,
                'prompt_version' => self::PROMPT_VERSION,
                'ai_interaction_id' => $answer->interaction->id,
                'created_by_user_id' => $actor->id,
            ])->save();

            foreach ($events as $index => [$event, $quote]) {
                $row = new AiProposalField;
                $row->forceFill([
                    'company_id' => $operation->company_id,
                    'ai_proposal_id' => $proposal->id,
                    'path' => 'event.'.($index + 1),
                    'status' => ProposalFieldStatus::Pending,
                    'proposed_value' => $event->encode(),
                    'quote' => mb_substr($quote, 0, 1000),
                    'current_value' => null,
                ])->save();
            }

            return $proposal->load('fields');
        });
    }

    /**
     * @return list<array{0: ProposedSofEvent, 1: string}>
     */
    public function parse(string $answer): array
    {
        $json = json_decode($this->json($answer), true);
        $rows = is_array($json) && is_array($json['events'] ?? null) ? $json['events'] : [];
        $events = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            if (! is_array($row) || count($events) >= self::MAX_EVENTS) {
                continue;
            }
            $quote = is_string($row['quote'] ?? null) ? trim($row['quote']) : '';
            if ($quote === '') {
                continue;
            }

            $encoded = implode('|', [
                is_string($row['type'] ?? null) ? $row['type'] : '',
                is_string($row['port_side'] ?? null) ? $row['port_side'] : '',
                is_string($row['start'] ?? null) ? $row['start'] : '',
                is_string($row['end'] ?? null) ? $row['end'] : '',
            ]);

            try {
                $event = $this->schema->decode('event.'.($index + 1), $encoded);
            } catch (InvalidProposal) {
                // Not a usable entry: dropping it is safer than asking someone to review a guess.
                continue;
            }

            // The same entry twice is the document being read twice, not two events.
            if (in_array($event->encode(), $seen, true)) {
                continue;
            }
            $seen[] = $event->encode();
            $events[] = [$event, $quote];
        }

        return $events;
    }

    /**
     * @throws AiUnavailable
     */
    private function attachment(Document $document): AiAttachment
    {
        if (! AiAttachment::supports($document->mime_type)) {
            throw new AiUnavailable('ai.errors.unsupported_document', $document->mime_type);
        }

        $disk = $this->filesystem->disk('documents');
        $contents = $disk->exists($document->storage_path) ? (string) $disk->get($document->storage_path) : '';
        if ($contents === '' || hash('sha256', $contents) !== $document->sha256) {
            throw new AiUnavailable('ai.errors.document_unreadable', $document->title);
        }

        return new AiAttachment($contents, $document->mime_type, $document->original_filename);
    }

    private function json(string $answer): string
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');

        return $start === false || $end === false || $end < $start ? '{}' : substr($answer, $start, $end - $start + 1);
    }
}
