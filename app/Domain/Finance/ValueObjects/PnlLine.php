<?php

declare(strict_types=1);

namespace App\Domain\Finance\ValueObjects;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\PnlSection;
use App\Domain\Money\ValueObjects\ConvertedMoney;
use App\Domain\Money\ValueObjects\Money;
use Carbon\CarbonImmutable;

/**
 * One line of the P&L, valued twice: with the rate of its own date (what the result is built on) and with the
 * rate of the report date (what it would be worth today). A line whose rate is missing keeps both null and is
 * listed separately rather than counted as zero.
 */
final readonly class PnlLine
{
    public function __construct(
        public PnlSection $section,
        public string $label,
        public ?CostCategory $category,
        public Money $original,
        public CarbonImmutable $on,
        public ?ConvertedMoney $historical = null,
        public ?ConvertedMoney $closing = null,
        public ?string $reference = null,
        public ?string $note = null,
    ) {}

    public function isConverted(): bool
    {
        return $this->historical !== null && $this->closing !== null;
    }

    /**
     * The rate movement on this line alone: what it is worth at the report date minus what it was booked at.
     */
    public function fxEffect(): ?Money
    {
        if ($this->historical === null || $this->closing === null) {
            return null;
        }

        return $this->closing->converted->minus($this->historical->converted);
    }
}
