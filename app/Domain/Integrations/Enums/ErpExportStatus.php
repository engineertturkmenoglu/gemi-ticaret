<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Enums;

enum ErpExportStatus: string
{
    case Prepared = 'prepared';
    case Delivered = 'delivered';
    case Failed = 'failed';

    public function label(): string
    {
        return __('integrations.erp.statuses.'.$this->value);
    }
}
