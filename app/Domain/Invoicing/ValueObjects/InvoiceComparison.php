<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\ValueObjects;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Money\ValueObjects\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Billed vs expected for one category of a received invoice.
 */
final readonly class InvoiceComparison
{
    public ?Money $variance;

    public ?BigDecimal $variancePct;

    public function __construct(
        public CostCategory $category,
        public Money $billed,
        public ?Money $expected,
        public string $basis,
        public ?bool $withinTolerance = null,
    ) {
        $this->variance = $expected !== null ? $billed->minus($expected) : null;
        $this->variancePct = $expected !== null && ! $expected->isZero() && $this->variance !== null
            ? $this->variance->amount->multipliedBy(100)->dividedBy($expected->amount, 2, RoundingMode::HalfUp)
            : null;
    }

    public function isOverbilled(): bool
    {
        return $this->withinTolerance === false && $this->variance !== null && $this->variance->amount->isPositive();
    }
}
