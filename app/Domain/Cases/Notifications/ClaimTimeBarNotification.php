<?php

declare(strict_types=1);

namespace App\Domain\Cases\Notifications;

use App\Support\Notifications\TenantDatabaseChannel;
use App\Support\Notifications\TenantNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A receivable claim is running out of time (or has run out) before submission.
 */
final class ClaimTimeBarNotification extends Notification implements ShouldQueue, TenantNotification
{
    use Queueable;

    public function __construct(
        public readonly int $company,
        public readonly string $companyName,
        public readonly string $caseUlid,
        public readonly string $reference,
        public readonly string $title,
        public readonly string $timeBarOn,
        public readonly int $daysLeft,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function companyId(): int
    {
        return $this->company;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [TenantDatabaseChannel::class, 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->daysLeft < 0 ? 'missed' : 'approaching';

        return (new MailMessage)
            ->subject(__('cases.time_bar_mail.subject_'.$key, ['reference' => $this->reference, 'days' => $this->daysLeft]))
            ->line(__('cases.time_bar_mail.line_'.$key, ['reference' => $this->reference, 'title' => $this->title, 'date' => $this->timeBarOn, 'days' => $this->daysLeft, 'company' => $this->companyName]))
            ->action(__('cases.time_bar_mail.action'), $this->url);
    }

    /**
     * @return array<string, string|int>
     */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'claim_time_bar', 'case' => $this->caseUlid, 'reference' => $this->reference, 'title' => $this->title, 'time_bar_on' => $this->timeBarOn, 'days_left' => $this->daysLeft, 'url' => $this->url];
    }
}
