<?php

declare(strict_types=1);

namespace App\Domain\Cases\DTOs;

use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Counterparty;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class CaseData
{
    public function __construct(
        public CaseType $type,
        public string $title,
        public string $currency,
        public ?string $description = null,
        public ?Counterparty $counterparty = null,
        public ?User $owner = null,
        public ?string $amountDetected = null,
        public ?string $amountClaimed = null,
        public ?Quantity $quantity = null,
        public ?CarbonImmutable $timeBarOn = null,
        public ClaimDirection $direction = ClaimDirection::Receivable,
        /** The rate this claim is valued at; null falls back to the rate stored for its date. */
        public ?string $exchangeRate = null,
    ) {}
}
