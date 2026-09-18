<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Enums;

enum ErpExportKind: string
{
    case Invoices = 'invoices';
    case Costs = 'costs';

    public function label(): string
    {
        return __('integrations.erp.kinds.'.$this->value);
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
