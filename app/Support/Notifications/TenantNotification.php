<?php

declare(strict_types=1);

namespace App\Support\Notifications;

interface TenantNotification
{
    public function companyId(): int;
}
