<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

/**
 * Who loads and discharges the ship under a charter: on liner terms the owner, in the freight; "free in" and "free
 * out" leave loading or discharging to the charterer, and FIOS/FIOST add stowing and trimming.
 */
enum CargoHandling: string
{
    case Liner = 'liner';
    case FreeIn = 'fi';
    case FreeOut = 'fo';
    case FreeInOut = 'fio';
    case FreeInOutStowed = 'fios';
    case FreeInOutStowedTrimmed = 'fiost';

    public function chartererLoads(): bool
    {
        return in_array($this, [self::FreeIn, self::FreeInOut, self::FreeInOutStowed, self::FreeInOutStowedTrimmed], true);
    }

    public function chartererDischarges(): bool
    {
        return in_array($this, [self::FreeOut, self::FreeInOut, self::FreeInOutStowed, self::FreeInOutStowedTrimmed], true);
    }

    /**
     * The short code a desk writes in a sentence: Liner, FI, FO, FIO, FIOS, FIOST.
     */
    public function code(): string
    {
        return $this === self::Liner ? 'Liner' : strtoupper($this->value);
    }

    public function label(): string
    {
        return __('contracts.cargo_handling_terms.'.$this->value);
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
