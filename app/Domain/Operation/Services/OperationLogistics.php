<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Operation\Enums\LogisticsModel;
use App\Models\Contract;
use App\Models\Operation;

/**
 * Who moves an operation's cargo off the port, read from the sales contracts linked to it: when every sale leaves
 * the trucking to its buyer the cargo stops being ours at the ship's rail; when every sale is delivered at the
 * buyer's place it is all on our trucks; anything in between is mixed. An operation with no sale yet keeps the
 * product's long-standing assumption — our trucks.
 */
final readonly class OperationLogistics
{
    public function for(Operation $operation): LogisticsModel
    {
        $sales = $operation->loadMissing('contracts')->contracts
            ->filter(fn (Contract $contract): bool => $contract->contract_type === ContractType::Sales && $contract->status !== ContractStatus::Terminated);

        if ($sales->isEmpty()) {
            return LogisticsModel::Ours;
        }

        $buyers = $sales->filter(fn (Contract $contract): bool => $contract->effectiveInlandLogistics() === InlandLogistics::Buyer)->count();

        return match ($buyers) {
            0 => LogisticsModel::Ours,
            $sales->count() => LogisticsModel::Buyer,
            default => LogisticsModel::Mixed,
        };
    }
}
