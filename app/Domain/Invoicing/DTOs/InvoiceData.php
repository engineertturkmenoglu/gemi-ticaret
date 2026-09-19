<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\DTOs;

use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Document;
use Carbon\CarbonImmutable;

final readonly class InvoiceData
{
    public function __construct(
        public InvoiceDirection $direction,
        public InvoiceStage $stage,
        public Counterparty $counterparty,
        public string $number,
        public CarbonImmutable $issueDate,
        public string $currency,
        public ?CarbonImmutable $dueDate = null,
        public ?Contract $contract = null,
        public ?Document $document = null,
        public ?string $taxAmount = null,
        public ?string $notes = null,
        /** The rate a person chose at the moment of the transaction; null falls back to the stored rate. */
        public ?string $exchangeRate = null,
    ) {}
}
