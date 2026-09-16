<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\DTOs;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Measurement\ValueObjects\Quantity;

final readonly class InvoiceLineData
{
    public function __construct(
        public CostCategory $category,
        public string $description,
        public string $amount,
        public ?Quantity $quantity = null,
        public ?string $unit = null,
        public ?string $unitPrice = null,
        public ?string $basis = null,
        public int $sortOrder = 100,
    ) {}
}
