<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\Enums;

enum CounterpartyType: string
{
    case Supplier = 'supplier';
    case Buyer = 'buyer';
    case Shipowner = 'shipowner';
    case Charterer = 'charterer';
    case Broker = 'broker';
    case Agent = 'agent';
    case Surveyor = 'surveyor';
    case Carrier = 'carrier';
    case Stevedore = 'stevedore';
    case Warehouse = 'warehouse';
    case Bank = 'bank';
    case Insurer = 'insurer';
    case Other = 'other';

    public function label(): string
    {
        return __('counterparties.types.'.$this->value);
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
