<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use Brick\Math\RoundingMode;

/**
 * A contract price per unit of quantity (e.g. 118.50 USD per metric tonne), used to value variances.
 */
final readonly class UnitPrice
{
    public function __construct(
        public Money $price,
        public UnitOfMeasure $unit,
        public EvidenceSource $source,
    ) {}

    public function valueOf(Quantity $quantity): Money
    {
        $units = $quantity->in($this->unit, 9, RoundingMode::HalfUp);

        return Money::of($this->price->amount->multipliedBy($units), $this->price->currency, RoundingMode::HalfUp);
    }

    /**
     * @return array<string, string>
     */
    public function canonical(): array
    {
        return ['p' => $this->price->toStorage(), 'c' => $this->price->currency, 'u' => $this->unit->value, 's' => $this->source->ulid];
    }
}
