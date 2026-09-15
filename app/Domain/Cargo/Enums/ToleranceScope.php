<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Enums;

/**
 * Whether a tolerance applies to each transport leg (e.g. per truck, weighbridge accuracy) or to the
 * whole operation (e.g. BL vs outturn).
 */
enum ToleranceScope: string
{
    case Leg = 'leg';
    case Operation = 'operation';

    public function label(): string
    {
        return __('cargo.tolerance.scopes.'.$this->value);
    }
}
