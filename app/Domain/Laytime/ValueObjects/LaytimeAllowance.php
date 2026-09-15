<?php

declare(strict_types=1);

namespace App\Domain\Laytime\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Laytime allowed: a fixed number of hours, or cargo quantity ÷ agreed rate per day
 * (e.g. 18,500 t at 8,000 t per day = 2.3125 days = 3,330 minutes), rounded half-up to the minute.
 */
final readonly class LaytimeAllowance
{
    private function __construct(
        public ?string $fixedHours,
        public ?Quantity $quantity,
        public ?Quantity $ratePerDay,
    ) {}

    public static function fixedHours(string $hours): self
    {
        if (! BigDecimal::of($hours)->isPositive()) {
            throw new InvalidArgumentException('Laytime hours must be positive.');
        }

        return new self($hours, null, null);
    }

    public static function atRate(Quantity $quantity, Quantity $ratePerDay): self
    {
        if ($quantity->dimension !== $ratePerDay->dimension || ! $ratePerDay->base->isPositive() || ! $quantity->base->isPositive()) {
            throw new InvalidArgumentException('Laytime at rate needs a positive quantity and rate of the same dimension.');
        }

        return new self(null, $quantity, $ratePerDay);
    }

    public function minutes(): int
    {
        if ($this->fixedHours !== null) {
            return BigDecimal::of($this->fixedHours)->multipliedBy(60)->toScale(0, RoundingMode::HalfUp)->toInt();
        }

        /** @var Quantity $quantity */
        $quantity = $this->quantity;
        /** @var Quantity $rate */
        $rate = $this->ratePerDay;

        return $quantity->base->multipliedBy(1440)->dividedBy($rate->base, 0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * @return array<string, string|null>
     */
    public function canonical(): array
    {
        return ['h' => $this->fixedHours, 'q' => $this->quantity?->toStorage(), 'r' => $this->ratePerDay?->toStorage()];
    }
}
