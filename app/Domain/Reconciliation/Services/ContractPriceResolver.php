<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Services;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Strategies\BulkWeight\EvidenceSource;
use App\Domain\Reconciliation\Strategies\BulkWeight\UnitPrice;
use App\Models\Contract;
use App\Models\Operation;

/**
 * Valuation price for variances: the operation's purchase contract (cost of goods lost), else its
 * sales contract — a fixed price per unit of the reconciled dimension. Formula prices are not valued.
 */
final class ContractPriceResolver
{
    /**
     * @param  list<string>  $notes
     */
    public function resolve(Operation $operation, Dimension $dimension, array &$notes): ?UnitPrice
    {
        $contracts = $operation->contracts()->whereIn('contract_type', [ContractType::Purchase, ContractType::Sales])
            ->where('status', '!=', ContractStatus::Terminated)->get()
            ->sortBy(fn (Contract $c) => $c->contract_type === ContractType::Purchase ? 0 : 1);

        $formulaOnly = false;
        $otherUnit = false;
        foreach ($contracts as $contract) {
            $unit = UnitOfMeasure::tryFrom((string) $contract->price_unit);
            $price = $contract->unitPrice();
            if ($contract->price_basis === PriceBasis::Fixed && $price !== null && $unit !== null) {
                if ($unit->dimension() !== $dimension) {
                    $otherUnit = true;

                    continue;
                }
                if ($contract->contract_type === ContractType::Sales) {
                    $notes[] = 'valued_at_sales_price';
                }

                return new UnitPrice($price, $unit, new EvidenceSource('contract', $contract->ulid, $contract->reference));
            }
            $formulaOnly = $formulaOnly || $contract->price_basis === PriceBasis::Formula;
        }

        if ($formulaOnly) {
            $notes[] = 'formula_price_not_valued';
        }
        if ($otherUnit) {
            $notes[] = 'price_in_other_unit';
        }

        return null;
    }
}
