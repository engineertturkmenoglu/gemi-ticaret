<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\DTOs\CarrierRateData;
use App\Domain\Finance\Exceptions\InvalidFinanceRecord;
use App\Domain\Money\ValueObjects\Money;
use App\Models\CarrierRate;
use App\Models\User;
use Brick\Math\BigDecimal;
use Throwable;

final class SaveCarrierRate
{
    public function __invoke(User $actor, CarrierRateData $data, ?CarrierRate $rate = null): CarrierRate
    {
        if (! in_array(CounterpartyType::Carrier, $data->carrier->loadMissing('typeAssignments')->types(), true)) {
            throw new InvalidFinanceRecord('carrier', 'logistics.errors.not_a_carrier');
        }
        try {
            $amount = Money::of($data->amount, $data->currency);
            $minimum = $data->minimumCharge !== null ? Money::of($data->minimumCharge, $data->currency) : null;
        } catch (Throwable) {
            throw new InvalidFinanceRecord('amount', 'finance.errors.amount');
        }
        if (! $amount->amount->isPositive() || ($minimum !== null && $minimum->amount->isNegative())) {
            throw new InvalidFinanceRecord('amount', 'finance.errors.amount');
        }
        if ($data->validTo !== null && $data->validTo->lessThan($data->validFrom)) {
            throw new InvalidFinanceRecord('valid_to', 'finance.errors.validity');
        }

        $rate ??= new CarrierRate;
        $rate->forceFill([
            'carrier_id' => $data->carrier->id,
            'mode' => $data->mode,
            'commodity_id' => $data->commodity?->id,
            'load_port_id' => $data->loadPort?->id,
            'discharge_port_id' => $data->dischargePort?->id,
            'destination' => $data->destination !== null && trim($data->destination) !== '' ? trim($data->destination) : null,
            'basis' => $data->basis,
            'amount' => $amount->toStorage(),
            'currency' => $amount->currency,
            'minimum_charge' => $minimum?->toStorage(),
            'valid_from' => $data->validFrom->toDateString(),
            'valid_to' => $data->validTo?->toDateString(),
            'notes' => $data->notes !== null && trim($data->notes) !== '' ? trim($data->notes) : null,
            'created_by_user_id' => $actor->id,
        ])->save();

        // Sanity: BigDecimal of the stored amount must round-trip (guards silent precision loss).
        if (! BigDecimal::of($rate->amount)->isEqualTo($amount->amount)) {
            throw new InvalidFinanceRecord('amount', 'finance.errors.amount');
        }

        return $rate;
    }
}
