<?php

declare(strict_types=1);

namespace App\Domain\Money\ValueObjects;

/**
 * A rate and how it was obtained: typed by a person at the moment of the transaction, or taken from
 * the stored rates because nobody typed one. The distinction is what lets a converted figure say
 * "this is what we actually converted at" rather than "this is what the table said".
 */
final readonly class BookedRate
{
    public function __construct(
        public ExchangeRate $rate,
        /** TransactionRate::MANUAL or TransactionRate::STORED */
        public string $source,
    ) {}
}
