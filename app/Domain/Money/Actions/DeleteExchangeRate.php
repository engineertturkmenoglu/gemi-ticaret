<?php

declare(strict_types=1);

namespace App\Domain\Money\Actions;

use App\Domain\Money\Exceptions\InvalidRate;
use App\Models\CurrencyRate;

/**
 * Removes a company's own rate. Platform rates are shared and cannot be deleted by a tenant.
 */
final class DeleteExchangeRate
{
    public function __invoke(CurrencyRate $rate): void
    {
        if ($rate->isGlobal()) {
            throw new InvalidRate('rate', 'finance.errors.platform_rate');
        }

        $rate->delete();
    }
}
