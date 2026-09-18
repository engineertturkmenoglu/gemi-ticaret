<?php

declare(strict_types=1);

namespace App\Domain\Sof\Services;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Models\Operation;
use Carbon\CarbonImmutable;

/**
 * Hard rules for a single statement-of-facts entry. Softer, cross-event problems are chronology
 * warnings (SofChronology) so a real-world messy SOF can still be recorded faithfully.
 */
final class SofRules
{
    /** A statement of facts records what happened; allow only minimal clock skew into the future. */
    private const int FUTURE_TOLERANCE_MINUTES = 30;

    /**
     * @return list<DataConfidence>
     */
    public static function allowedConfidence(): array
    {
        // `ai_extracted` is not in the manual list: it is earned by confirming a proposal, not chosen from a
        // dropdown, so a typed event can never claim a document said something.
        return [...self::manualConfidence(), DataConfidence::AiExtracted];
    }

    /**
     * The confidences a person may pick when recording an event by hand.
     *
     * @return list<DataConfidence>
     */
    public static function manualConfidence(): array
    {
        return [DataConfidence::Confirmed, DataConfidence::Surveyor, DataConfidence::Imported, DataConfidence::Estimated, DataConfidence::Disputed];
    }

    public function assertValid(Operation $operation, SofEventData $data, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now('UTC');

        if ($operation->status->isTerminal()) {
            throw new InvalidSofEvent('type', 'sof.errors.operation_closed');
        }

        if (! $data->type->is_active) {
            throw new InvalidSofEvent('type', 'sof.errors.type_inactive');
        }

        if (! in_array($data->confidence, self::allowedConfidence(), true)) {
            throw new InvalidSofEvent('confidence', 'sof.errors.confidence');
        }

        $latest = $now->addMinutes(self::FUTURE_TOLERANCE_MINUTES);
        if ($data->occurredAt->greaterThan($latest) || ($data->endedAt !== null && $data->endedAt->greaterThan($latest))) {
            throw new InvalidSofEvent('occurred_at', 'sof.errors.future');
        }

        if (! $data->type->is_period && $data->endedAt !== null) {
            throw new InvalidSofEvent('ended_at', 'sof.errors.instant_has_end');
        }

        if ($data->endedAt !== null && ! $data->endedAt->greaterThan($data->occurredAt)) {
            throw new InvalidSofEvent('ended_at', 'sof.errors.end_before_start');
        }

        if ($data->sourceDocument !== null
            && ($data->sourceDocument->documentable_type !== $operation->getMorphClass() || $data->sourceDocument->documentable_id !== $operation->id)) {
            throw new InvalidSofEvent('source_document', 'sof.errors.document_other_record');
        }
    }
}
