<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Cases\Services\ClaimDocumentChecklist;
use App\Models\CaseFile;
use App\Models\CaseNote;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Moves a case through its workflow with evidence-based guards: a claim is submitted against someone for an
 * amount; "recovered" requires money actually received; write-offs and reopenings need a reason.
 */
final readonly class TransitionCase
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
        private CaseCalendar $calendar,
        private ClaimDocumentChecklist $checklist,
    ) {}

    public function __invoke(User $actor, CaseFile $case, CaseStatus $target, ?string $reason = null): CaseFile
    {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        return $this->db->transaction(function () use ($actor, $case, $target, $reason): CaseFile {
            $locked = CaseFile::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! in_array($target, $from->allowedTargets(), true)) {
                throw new InvalidCase('status', 'cases.errors.transition');
            }
            if ($target->requiresReasonFrom($from) && mb_strlen((string) $reason) < 5) {
                throw new InvalidCase('reason', 'cases.errors.reason_required');
            }
            if ($target === CaseStatus::Submitted && ($locked->counterparty_id === null || $locked->amount_claimed === null || ! BigDecimal::of($locked->amount_claimed)->isPositive())) {
                throw new InvalidCase('status', 'cases.errors.submit_requirements');
            }
            // A receivable claim goes out with its documents; submitting without them must be a conscious, recorded decision.
            if ($target === CaseStatus::Submitted && $locked->direction === ClaimDirection::Receivable) {
                $missing = $this->checklist->missing($locked);
                if ($missing !== [] && mb_strlen((string) $reason) < 5) {
                    throw new InvalidCase('reason', 'cases.errors.documents_missing');
                }
            }
            if ($target === CaseStatus::Recovered && ! BigDecimal::of($locked->amount_recovered)->isPositive()) {
                throw new InvalidCase('status', 'cases.errors.recovered_requires_money');
            }

            $now = CarbonImmutable::now('UTC');
            CaseFile::withoutGenericAudit(fn () => $locked->forceFill([
                'status' => $target,
                'submitted_at' => $target === CaseStatus::Submitted ? ($locked->submitted_at ?? $now) : $locked->submitted_at,
                'closed_at' => $target->isClosed() ? $now : null,
            ])->save());

            $note = new CaseNote;
            $note->forceFill([
                'case_file_id' => $locked->id, 'kind' => CaseNoteKind::StatusChange, 'body' => $reason,
                'from_status' => $from, 'to_status' => $target, 'occurred_on' => $this->calendar->today()->toDateString(), 'user_id' => $actor->id,
            ]);
            CaseNote::withoutGenericAudit(fn () => $note->save());

            $this->audit->record(AuditEvent::CaseStatusChanged, $locked, ['status' => $from->value], ['status' => $target->value], reason: $reason, actor: $actor);

            return $locked;
        });
    }
}
