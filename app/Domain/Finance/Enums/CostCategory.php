<?php

declare(strict_types=1);

namespace App\Domain\Finance\Enums;

/**
 * Cost lines of an operation. Credits (despatch earned, demurrage a buyer owes us, recoveries) are stored positive and
 * subtracted in the P&L.
 *
 * Laytime runs both ways: under a charter party or a purchase contract we pay demurrage and earn despatch, under a
 * sales contract the buyer pays us demurrage and we owe the buyer despatch — hence a category for each direction.
 */
enum CostCategory: string
{
    case Cargo = 'cargo';
    case Freight = 'freight';
    case Demurrage = 'demurrage';
    case Despatch = 'despatch';
    case DemurrageReceivable = 'demurrage_receivable';
    case DespatchPayable = 'despatch_payable';
    case Deadfreight = 'deadfreight';
    case PortCharges = 'port_charges';
    case Stevedoring = 'stevedoring';
    case InlandTransport = 'inland_transport';
    case Survey = 'survey';
    case Insurance = 'insurance';
    case Customs = 'customs';
    case Agency = 'agency';
    case Storage = 'storage';
    case Financing = 'financing';
    case ClaimRecovery = 'claim_recovery';
    case CargoLoss = 'cargo_loss';
    case Other = 'other';

    public function isCredit(): bool
    {
        return in_array($this, [self::Despatch, self::DemurrageReceivable, self::ClaimRecovery], true);
    }

    public function label(): string
    {
        return __('finance.categories.'.$this->value);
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
