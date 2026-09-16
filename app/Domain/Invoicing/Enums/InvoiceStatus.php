<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Enums;

use App\Domain\Invoicing\Enums\InvoiceDirection as Direction;

/**
 * Receivable: draft → issued → paid. Payable: draft → received → approved | rejected → paid.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Received = 'received';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('invoices.statuses.'.$this->value);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Received], true);
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Paid, self::Rejected, self::Cancelled], true);
    }

    /**
     * @return list<self>
     */
    public function targetsFor(Direction $direction): array
    {
        return match ($direction) {
            Direction::Receivable => match ($this) {
                self::Draft => [self::Issued, self::Cancelled],
                self::Issued => [self::Paid, self::Cancelled],
                default => [],
            },
            Direction::Payable => match ($this) {
                self::Draft => [self::Received, self::Cancelled],
                self::Received => [self::Approved, self::Rejected],
                self::Approved => [self::Paid, self::Rejected],
                self::Rejected => [self::Received],
                default => [],
            },
        };
    }

    public function requiresReason(): bool
    {
        return in_array($this, [self::Rejected, self::Cancelled], true);
    }
}
