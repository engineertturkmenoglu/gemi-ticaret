<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Enums;

enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
