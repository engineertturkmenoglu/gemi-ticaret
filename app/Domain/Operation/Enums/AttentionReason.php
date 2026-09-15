<?php

declare(strict_types=1);

namespace App\Domain\Operation\Enums;

/**
 * Deterministic exception rules that put an operation on the "requires attention" list.
 */
enum AttentionReason: string
{
    case EtaOverdue = 'eta_overdue';
    case EtaMissing = 'eta_missing';
    case BlQuantityMissing = 'bl_quantity_missing';
    case CounterpartiesMissing = 'counterparties_missing';
    case StatusBehindSof = 'status_behind_sof';

    public function label(): string
    {
        return __('operations.attention.'.$this->value);
    }
}
