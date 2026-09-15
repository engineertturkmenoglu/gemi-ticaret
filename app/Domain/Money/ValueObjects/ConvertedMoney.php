<?php

declare(strict_types=1);

namespace App\Domain\Money\ValueObjects;

use JsonSerializable;

/**
 * A conversion result that never loses its evidence: original amount, converted amount, and the
 * rate (value, source, date) that produced it.
 */
final readonly class ConvertedMoney implements JsonSerializable
{
    public function __construct(
        public Money $original,
        public Money $converted,
        public ?ExchangeRate $rate,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'original' => $this->original,
            'converted' => $this->converted,
            'rate' => $this->rate,
        ];
    }
}
