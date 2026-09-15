<?php

declare(strict_types=1);

namespace App\Domain\Sof\Enums;

enum SofCategory: string
{
    case Arrival = 'arrival';
    case Notice = 'notice';
    case Berthing = 'berthing';
    case CargoOperation = 'cargo_operation';
    case Survey = 'survey';
    case Stoppage = 'stoppage';
    case Documentation = 'documentation';
    case Departure = 'departure';
    case Other = 'other';

    public function label(): string
    {
        return __('sof.categories.'.$this->value);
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
