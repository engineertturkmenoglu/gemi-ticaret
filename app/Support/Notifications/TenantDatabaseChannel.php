<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * Database notifications tagged with the company they concern, so a user who belongs to several companies only sees
 * each company's notifications inside that company.
 */
final class TenantDatabaseChannel extends DatabaseChannel
{
    /**
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        return [
            ...parent::buildPayload($notifiable, $notification),
            'company_id' => $notification instanceof TenantNotification ? $notification->companyId() : null,
        ];
    }
}
