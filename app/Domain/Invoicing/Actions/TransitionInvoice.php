<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Exceptions\InvalidInvoice;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Models\Invoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Moves an invoice through its workflow. Issuing or receiving needs lines; rejecting or cancelling needs a reason.
 */
final readonly class TransitionInvoice
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
        private InvoiceReconciliation $reconciliation,
    ) {}

    public function __invoke(User $actor, Invoice $invoice, InvoiceStatus $target, ?string $reason = null): Invoice
    {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        return $this->db->transaction(function () use ($actor, $invoice, $target, $reason): Invoice {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! in_array($target, $from->targetsFor($locked->direction), true)) {
                throw new InvalidInvoice('status', 'invoices.errors.transition');
            }
            if ($target->requiresReason() && mb_strlen((string) $reason) < 5) {
                throw new InvalidInvoice('reason', 'invoices.errors.reason_required');
            }
            // Approving an invoice that bills more than the records support must be a conscious, recorded decision.
            if ($target === InvoiceStatus::Approved && $this->reconciliation->for($locked)['overbilled'] && mb_strlen((string) $reason) < 5) {
                throw new InvalidInvoice('reason', 'invoices.errors.overbilled_reason');
            }
            if (in_array($target, [InvoiceStatus::Issued, InvoiceStatus::Received], true)
                && (! BigDecimal::of($locked->total)->isPositive() || $locked->lines()->count() === 0)) {
                throw new InvalidInvoice('status', 'invoices.errors.needs_lines');
            }

            Invoice::withoutGenericAudit(fn () => $locked->forceFill([
                'status' => $target,
                'status_reason' => $reason,
                'status_changed_by_user_id' => $actor->id,
                'status_changed_at' => CarbonImmutable::now('UTC'),
            ])->save());

            $this->audit->record(AuditEvent::InvoiceStatusChanged, $locked, ['status' => $from->value], ['status' => $target->value],
                metadata: ['number' => $locked->number, 'direction' => $locked->direction->value, 'total' => $locked->total, 'currency' => $locked->currency], reason: $reason, actor: $actor);

            return $locked;
        });
    }
}
