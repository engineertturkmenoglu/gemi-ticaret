<?php

declare(strict_types=1);

namespace App\Domain\Document\Enums;

enum DocumentType: string
{
    case BillOfLading = 'bill_of_lading';
    case SalesContract = 'sales_contract';
    case PurchaseContract = 'purchase_contract';
    case CharterParty = 'charter_party';
    case NoticeOfReadiness = 'notice_of_readiness';
    case StatementOfFacts = 'statement_of_facts';
    case DraftSurveyReport = 'draft_survey_report';
    case WeighbridgeTicket = 'weighbridge_ticket';
    case CertificateOfQuality = 'certificate_of_quality';
    case Invoice = 'invoice';
    case Correspondence = 'correspondence';
    case ImportFile = 'import_file';
    case Other = 'other';

    public function label(): string
    {
        return __('documents.types.'.$this->value);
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
