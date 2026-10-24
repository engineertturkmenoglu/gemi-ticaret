<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

/**
 * The trade's qualifiers on an Incoterm for bulk cargo: FOB stowed and trimmed (the seller also pays for stowing and
 * trimming in the hold), free out (the buyer pays for discharging under a C-term), liner out (the ship's discharge
 * is in the freight).
 */
enum IncotermVariant: string
{
    case StowedTrimmed = 'stowed_trimmed';
    case FreeOut = 'free_out';
    case LinerOut = 'liner_out';

    public function label(): string
    {
        return __('contracts.incoterm_variants.'.$this->value);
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
