<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

/**
 * Evidence quality attached to every figure and KPI (SPEC §2). Ordered from strongest to weakest;
 * a derived figure is only as trustworthy as its weakest input.
 */
enum DataConfidence: string
{
    case Confirmed = 'confirmed';
    case Surveyor = 'surveyor';
    case Imported = 'imported';
    case AiExtracted = 'ai_extracted';
    case Calculated = 'calculated';
    case Estimated = 'estimated';
    case Disputed = 'disputed';
    case Missing = 'missing';

    public function rank(): int
    {
        return match ($this) {
            self::Confirmed => 0,
            self::Surveyor => 1,
            self::Imported => 2,
            self::AiExtracted => 3,
            self::Calculated => 4,
            self::Estimated => 5,
            self::Disputed => 6,
            self::Missing => 7,
        };
    }

    /**
     * @param  iterable<self>  $inputs
     */
    public static function weakest(iterable $inputs): self
    {
        $weakest = null;

        foreach ($inputs as $input) {
            if ($weakest === null || $input->rank() > $weakest->rank()) {
                $weakest = $input;
            }
        }

        return $weakest ?? self::Missing;
    }

    public function label(): string
    {
        return __('reconciliation.confidence.'.$this->value);
    }
}
