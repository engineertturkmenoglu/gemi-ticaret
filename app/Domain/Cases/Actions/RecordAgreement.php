<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Money\ValueObjects\Money;
use App\Models\CaseFile;
use App\Models\CaseNote;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * The amount both sides agreed on (claimed → agreed → settled). A later agreement replaces the earlier figure;
 * every agreement stays in the timeline.
 */
final readonly class RecordAgreement
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
        private CaseCalendar $calendar,
    ) {}

    public function __invoke(User $actor, CaseFile $case, string $amount, CarbonImmutable $agreedOn, ?string $note = null): CaseFile
    {
        try {
            $money = Money::of($amount, $case->currency);
        } catch (Throwable) {
            throw new InvalidCase('amount', 'cases.errors.amount');
        }
        if (! $money->amount->isPositive()) {
            throw new InvalidCase('amount', 'cases.errors.amount');
        }
        if ($this->calendar->isFuture($agreedOn)) {
            throw new InvalidCase('agreed_on', 'cases.errors.future');
        }

        return $this->db->transaction(function () use ($actor, $case, $money, $agreedOn, $note): CaseFile {
            $locked = CaseFile::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [CaseStatus::Submitted, CaseStatus::Negotiating], true)) {
                throw new InvalidCase('status', 'cases.errors.agreement_status');
            }

            $before = $locked->amount_agreed;
            CaseFile::withoutGenericAudit(fn () => $locked->forceFill(['amount_agreed' => $money->toStorage(), 'agreed_on' => $agreedOn->toDateString()])->save());

            $entry = new CaseNote;
            $entry->forceFill([
                'case_file_id' => $locked->id, 'kind' => CaseNoteKind::Agreement, 'body' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'amount' => $money->toStorage(), 'currency' => $money->currency, 'occurred_on' => $agreedOn->toDateString(), 'user_id' => $actor->id,
            ]);
            CaseNote::withoutGenericAudit(fn () => $entry->save());

            $this->audit->record(AuditEvent::CaseAgreementRecorded, $locked, ['amount_agreed' => $before], ['amount_agreed' => $locked->amount_agreed],
                metadata: ['agreed_on' => $agreedOn->toDateString(), 'currency' => $money->currency], actor: $actor);

            return $locked;
        });
    }
}
