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
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Money received (credit note, payment, set-off) against a submitted claim, in the case currency. The
 * case's recovered amount is the running sum of these entries.
 */
final readonly class RecordRecovery
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
        private CaseCalendar $calendar,
    ) {}

    public function __invoke(User $actor, CaseFile $case, string $amount, CarbonImmutable $receivedOn, ?string $reference = null, ?string $note = null): CaseNote
    {
        try {
            $money = Money::of($amount, $case->currency);
        } catch (Throwable) {
            throw new InvalidCase('amount', 'cases.errors.amount');
        }
        if (! $money->amount->isPositive()) {
            throw new InvalidCase('amount', 'cases.errors.amount');
        }
        if ($this->calendar->isFuture($receivedOn)) {
            throw new InvalidCase('received_on', 'cases.errors.future');
        }

        return $this->db->transaction(function () use ($actor, $case, $money, $receivedOn, $reference, $note): CaseNote {
            $locked = CaseFile::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [CaseStatus::Submitted, CaseStatus::Negotiating, CaseStatus::Recovered], true)) {
                throw new InvalidCase('status', 'cases.errors.recovery_status');
            }

            $entry = new CaseNote;
            $entry->forceFill([
                'case_file_id' => $locked->id, 'kind' => CaseNoteKind::Recovery, 'body' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'amount' => $money->toStorage(), 'currency' => $money->currency,
                'external_reference' => $reference !== null && trim($reference) !== '' ? mb_substr(trim($reference), 0, 100) : null,
                'occurred_on' => $receivedOn->toDateString(), 'user_id' => $actor->id,
            ]);
            CaseNote::withoutGenericAudit(fn () => $entry->save());

            $before = $locked->amount_recovered;
            $total = BigDecimal::of($before)->plus($money->amount);
            CaseFile::withoutGenericAudit(fn () => $locked->forceFill(['amount_recovered' => Money::of($total, $money->currency)->toStorage()])->save());

            $this->audit->record(AuditEvent::CaseRecoveryRecorded, $locked, ['amount_recovered' => $before], ['amount_recovered' => $locked->amount_recovered],
                metadata: ['amount' => $money->toStorage(), 'currency' => $money->currency, 'received_on' => $receivedOn->toDateString(), 'reference' => $entry->external_reference], actor: $actor);

            return $entry;
        });
    }
}
