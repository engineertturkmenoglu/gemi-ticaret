<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

use App\Domain\Counterparty\Enums\CounterpartyType;

enum ContractType: string
{
    case Sales = 'sales';
    case Purchase = 'purchase';
    case VoyageCharter = 'voyage_charter';
    case ContractOfAffreightment = 'coa';
    case TimeCharter = 'time_charter';
    case Logistics = 'logistics';

    /**
     * Counterparty roles that can sign this kind of contract with us.
     *
     * @return list<CounterpartyType>
     */
    public function counterpartyTypes(): array
    {
        return match ($this) {
            self::Sales => [CounterpartyType::Buyer],
            self::Purchase => [CounterpartyType::Supplier],
            self::VoyageCharter, self::ContractOfAffreightment, self::TimeCharter => [CounterpartyType::Shipowner, CounterpartyType::Charterer],
            self::Logistics => [CounterpartyType::Carrier],
        };
    }

    /**
     * A contract for the ship herself — voyage, contract of affreightment or time charter: we pay the freight or hire.
     */
    public function isCharter(): bool
    {
        return in_array($this, [self::VoyageCharter, self::ContractOfAffreightment, self::TimeCharter], true);
    }

    public function label(): string
    {
        return __('contracts.types.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
