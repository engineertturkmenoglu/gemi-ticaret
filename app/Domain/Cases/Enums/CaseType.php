<?php

declare(strict_types=1);

namespace App\Domain\Cases\Enums;

use App\Domain\Anomaly\Enums\AnomalyRule;

enum CaseType: string
{
    case SupplierShortLoad = 'supplier_short_load';
    case CarrierLoss = 'carrier_loss';
    case CargoDamage = 'cargo_damage';
    case SurveyorError = 'surveyor_error';
    case InvoiceOverbilling = 'invoice_overbilling';
    case Demurrage = 'demurrage';
    case Deadfreight = 'deadfreight';
    case Other = 'other';

    public function label(): string
    {
        return __('cases.types.'.$this->value);
    }

    /**
     * The usual claim a detected anomaly leads to (the user can change it).
     */
    public static function suggestedFor(AnomalyRule $rule): self
    {
        return match ($rule) {
            AnomalyRule::LegShortage, AnomalyRule::OverdueInTransit, AnomalyRule::PhotoEvidenceReview, AnomalyRule::DuplicateTicket => self::CarrierLoss,
            AnomalyRule::InvoiceOverbilling => self::InvoiceOverbilling,
            AnomalyRule::Deadfreight, AnomalyRule::ReconciliationOutsideTolerance => self::SupplierShortLoad,
            default => self::Other,
        };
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
