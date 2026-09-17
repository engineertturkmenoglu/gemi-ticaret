<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Enums;

/**
 * What an AI call was for. Every interaction is logged under one of these so spend and failures
 * can be read per feature, and so a feature can be traced back from the log.
 */
enum AiPurpose: string
{
    case ConnectionTest = 'connection_test';
    case ExplainOperation = 'explain_operation';
    case ExtractContract = 'extract_contract';
    case ExtractSof = 'extract_sof';
    case ExecutiveReading = 'executive_reading';
    case ClaimLetter = 'claim_letter';

    public function label(): string
    {
        return __('ai.purposes.'.$this->value);
    }

    /**
     * Interpretation only reads deterministic figures; extraction proposes values a person must confirm.
     */
    public function proposesData(): bool
    {
        return in_array($this, [self::ExtractContract, self::ExtractSof], true);
    }
}
