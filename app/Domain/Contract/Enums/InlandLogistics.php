<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

/**
 * Who trucks the cargo from the discharge port to its destination under a sale.
 */
enum InlandLogistics: string
{
    case Ours = 'ours';
    case Buyer = 'buyer';

    public function label(): string
    {
        return __('contracts.inland_logistics.'.$this->value);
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
