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
use App\Models\AiProposal;
use App\Models\AiProposalField;
use App\Models\Contract;
use App\Models\Document;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Factory as Filesystem;
use Illuminate\Database\ConnectionInterface;

/**
 * Reads contract terms out of a charter party or sales contract and writes them down as a **proposal**: a
 * value per field with the quote it came from. Nothing reaches the contract here — a person accepts, edits or
 * rejects each field first (ADR-054).
 *
 * A proposed value is kept only if it is of the right type for its column and comes with a quote from the
 * document. A term with no quote is a claim without evidence, so it is dropped rather than shown.
 */
final readonly class ExtractContractTerms
{
    public const string PROMPT_VERSION = 'contract-terms@1';

    private const string SYSTEM = <<<'PROMPT'
        You read shipping contracts and charter parties for a cargo operations team, and you propose structured
        values for a human to confirm. You never decide anything.

        Return JSON only, with this exact shape and nothing else:
        {"fields":[{"path":"<one of the allowed paths>","value":"<the value as plain text>","quote":"<the exact words from the document that say so, at most 200 characters>"}]}

        Rules:
        - Only these paths, with the meaning given: %s
        - Every field must carry a `quote` copied verbatim from the document. If a term is not stated in the
          document, leave the field out entirely. Never infer a market-standard value, never carry a value over
          from another clause, and never guess.
        - Values must be plain: dates as YYYY-MM-DD, numbers as digits with a dot for decimals and no thousands
          separators or units inside the number, currencies as three letters, enumerations exactly as listed.
        - Quantities, rates and money keep the document's own figures. Do not convert units or currencies.
        - If the document is unreadable or is not a contract, return {"fields":[]}.
        PROMPT;

    public function __construct(
        private ContractTermSchema $schema,
        private AiGateway $gateway,
        private Filesystem $filesystem,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function from(User $actor, Contract $contract, Document $document): AiProposal
    {
        $attachment = $this->attachment($document);
        $hints = [];
        foreach ($this->schema->definitions() as $path => $definition) {
            $hints[] = $path.' ('.$definition['hint'].')';
        }

        $answer = $this->gateway->ask($actor, new AiPrompt(
            purpose: AiPurpose::ExtractContract,
            version: self::PROMPT_VERSION,
            system: sprintf(self::SYSTEM, implode('; ', $hints)),
            user: 'Read the attached document and propose the contract terms it states. JSON only.',
            maxTokens: 2000,
            attachment: $attachment,
            subject: $contract,
        ));

        $fields = $this->parse($answer->text);
        if ($fields === []) {
            // Nothing quotable came back. The call is already in the interaction log; an empty proposal
            // would only sit on the contract asking to be reviewed.
            throw new AiUnavailable('ai.proposal.nothing_found');
        }

        return $this->db->transaction(function () use ($actor, $contract, $document, $answer, $fields): AiProposal {
            $proposal = new AiProposal;
            $proposal->forceFill([
                'company_id' => $contract->company_id,
                'purpose' => AiPurpose::ExtractContract,
                'status' => ProposalStatus::Pending,
                'subject_type' => $contract->getMorphClass(),
                'subject_id' => $contract->id,
                'document_id' => $document->id,
                'source_name' => $document->title,
                'prompt_version' => self::PROMPT_VERSION,
                'ai_interaction_id' => $answer->interaction->id,
                'created_by_user_id' => $actor->id,
            ])->save();

            foreach ($fields as $path => $field) {
                $row = new AiProposalField;
                $row->forceFill([
                    'company_id' => $contract->company_id,
                    'ai_proposal_id' => $proposal->id,
                    'path' => $path,
                    'status' => ProposalFieldStatus::Pending,
                    'proposed_value' => $field['value'],
                    'quote' => mb_substr($field['quote'], 0, 1000),
                    'current_value' => $this->schema->current($contract, $path),
                ])->save();
            }

            return $proposal->load('fields');
        });
    }

    /**
     * Only well-typed, quoted values survive; everything else the model said is discarded here.
     *
     * @return array<string, array{value: string, quote: string}>
     */
    public function parse(string $answer): array
    {
        $json = json_decode($this->json($answer), true);
        $rows = is_array($json) && is_array($json['fields'] ?? null) ? $json['fields'] : [];
        $fields = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $path = is_string($row['path'] ?? null) ? $row['path'] : '';
            $value = isset($row['value']) && (is_string($row['value']) || is_numeric($row['value'])) ? (string) $row['value'] : '';
            $quote = is_string($row['quote'] ?? null) ? trim($row['quote']) : '';
            if (! $this->schema->has($path) || $quote === '' || isset($fields[$path])) {
                continue;
            }

            try {
                $fields[$path] = ['value' => $this->schema->normalise($path, $value), 'quote' => $quote];
            } catch (InvalidProposal) {
                // A value of the wrong shape is not a proposal: silently dropping it is safer than showing it.
                continue;
            }
        }

        return $fields;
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
