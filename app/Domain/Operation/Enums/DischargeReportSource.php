<?php

declare(strict_types=1);

namespace App\Domain\Operation\Enums;

use App\Domain\Reconciliation\Enums\DataConfidence;

/**
 * Who reported a discharge figure. The confidence follows: an independent surveyor's tally is a surveyor figure,
 * everyone else's is a report taken in from outside.
 */
enum DischargeReportSource: string
{
    case Agent = 'agent';
    case Stevedore = 'stevedore';
    case Surveyor = 'surveyor';
    case Terminal = 'terminal';
    case Master = 'master';

    public function label(): string
    {
        return __('quantities.reports.sources.'.$this->value);
    }

    public function confidence(): DataConfidence
    {
        return $this === self::Surveyor ? DataConfidence::Surveyor : DataConfidence::Imported;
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
