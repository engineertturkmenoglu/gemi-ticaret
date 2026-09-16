<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Exceptions\InvalidFinanceRecord;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Cost;
use App\Models\Operation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * A manually entered cost or credit of an operation. Derived lines are written by SyncDerivedCosts and cannot be
 * edited here — they follow their source.
 */
final class SaveCost
{
    public function __invoke(User $actor, Operation $operation, CostData $data, ?Cost $cost = null): Cost
    {
        if ($cost !== null && $cost->source !== CostSource::Manual) {
            throw new InvalidFinanceRecord('cost', 'finance.errors.derived_cost');
        }
        try {
            $amount = Money::of($data->amount, $data->currency);
        } catch (Throwable) {
            throw new InvalidFinanceRecord('amount', 'finance.errors.amount');
        }
        if (! $amount->amount->isPositive()) {
            throw new InvalidFinanceRecord('amount', 'finance.errors.amount');
        }
        if (mb_strlen(trim($data->description)) < 3) {
            throw new InvalidFinanceRecord('description', 'finance.errors.description');
        }
        if ($data->incurredOn->greaterThan(CarbonImmutable::now('UTC')->addDay())) {
            throw new InvalidFinanceRecord('incurred_on', 'finance.errors.future_date');
        }
        if ($data->document !== null && ($data->document->documentable_type !== 'operation' || $data->document->documentable_id !== $operation->id)) {
            throw new InvalidFinanceRecord('document', 'quantities.errors.document_not_in_operation');
        }

        $cost ??= new Cost;
        $cost->forceFill([
            'operation_id' => $operation->id,
            'category' => $data->category,
            'status' => $data->status,
            'source' => CostSource::Manual,
            'source_type' => null,
            'source_id' => null,
            'counterparty_id' => $data->counterparty?->id,
            'contract_id' => $data->contract?->id,
            'document_id' => $data->document?->id,
            'description' => trim($data->description),
            'amount' => $amount->toStorage(),
            'currency' => $amount->currency,
            'dimension' => $data->quantity?->dimension,
            'quantity_base' => $data->quantity?->toStorage(),
            'unit_rate' => $data->unitRate,
            'unit' => $data->unit,
            'incurred_on' => $data->incurredOn->toDateString(),
            'created_by_user_id' => $actor->id,
        ])->save();

        return $cost;
    }
}
