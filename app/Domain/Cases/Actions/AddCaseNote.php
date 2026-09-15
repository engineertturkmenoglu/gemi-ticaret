<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Cases\Services\CaseCalendar;
use App\Models\CaseFile;
use App\Models\CaseNote;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * An internal note or a logged piece of correspondence (sent or received) on a case.
 */
final readonly class AddCaseNote
{
    public function __construct(private CaseCalendar $calendar) {}

    public function __invoke(User $actor, CaseFile $case, CaseNoteKind $kind, string $body, CarbonImmutable $occurredOn, ?string $direction = null, ?string $externalReference = null): CaseNote
    {
        if (! in_array($kind, [CaseNoteKind::Note, CaseNoteKind::Correspondence], true)) {
            throw new InvalidCase('kind', 'cases.errors.note_kind');
        }
        if (mb_strlen(trim($body)) < 2) {
            throw new InvalidCase('body', 'cases.errors.body');
        }
        if ($kind === CaseNoteKind::Correspondence && ! in_array($direction, ['in', 'out'], true)) {
            throw new InvalidCase('direction', 'cases.errors.direction');
        }
        if ($this->calendar->isFuture($occurredOn)) {
            throw new InvalidCase('occurred_on', 'cases.errors.future');
        }

        $note = new CaseNote;
        $note->forceFill([
            'case_file_id' => $case->id,
            'kind' => $kind,
            'body' => trim($body),
            'direction' => $kind === CaseNoteKind::Correspondence ? $direction : null,
            'external_reference' => $externalReference !== null && trim($externalReference) !== '' ? mb_substr(trim($externalReference), 0, 100) : null,
            'occurred_on' => $occurredOn->toDateString(),
            'user_id' => $actor->id,
        ])->save();

        return $note;
    }
}
