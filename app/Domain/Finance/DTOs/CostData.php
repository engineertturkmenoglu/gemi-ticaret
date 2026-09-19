<?php

declare(strict_types=1);

namespace App\Domain\Finance\DTOs;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Document;
use Carbon\CarbonImmutable;

final readonly class CostData
{
    public function __construct(
        public CostCategory $category,
        public CostStatus $status,
        public string $description,
        public string $amount,
        public string $currency,
        public CarbonImmutable $incurredOn,
        public ?Counterparty $counterparty = null,
        public ?Contract $contract = null,
        public ?Document $document = null,
        public ?Quantity $quantity = null,
        public ?string $unitRate = null,
        public ?string $unit = null,
        /** The rate a person chose at the moment of the transaction; null falls back to the stored rate. */
        public ?string $exchangeRate = null,
    ) {}
}
