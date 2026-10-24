<?php

declare(strict_types=1);

namespace App\Domain\Finance\ValueObjects;

use App\Domain\Finance\Enums\CostCategory;

/**
 * One cost element of an operation — freight, insurance, loading, discharge, inland transport, customs — with who
 * pays it under the contracts, why, and whether the recorded costs agree.
 *
 * payer:  us | counterparty | unknown
 * status: ok | missing (ours, nothing recorded) | pending (ours, not booked yet before arrival)
 *         | unexpected (theirs, yet recorded here) | advisable | unknown
 */
final readonly class ResponsibilityLine
{
    /**
     * @param  list<CostCategory>  $categories  where a recorded cost for this element is looked for
     * @param  array<string, string>  $because  the translation key and its replacements explaining the payer
     */
    public function __construct(
        public string $element,
        public string $payer,
        public string $status,
        public array $categories,
        public string $reasonKey,
        public array $because = [],
        public int $recorded = 0,
    ) {}

    public function needsAttention(): bool
    {
        return in_array($this->status, ['missing', 'unexpected'], true);
    }
}
