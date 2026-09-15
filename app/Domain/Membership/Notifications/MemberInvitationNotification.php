<?php

declare(strict_types=1);

namespace App\Domain\Membership\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued after commit; the tenant travels in the job's Context. The plain token only exists in
 * this payload and the email (the database stores its hash).
 */
final class MemberInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $companyName,
        public readonly string $inviterName,
        public readonly string $acceptUrl,
        public readonly int $expiresInDays,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('members.mail.subject', ['company' => $this->companyName]))
            ->greeting(__('members.mail.greeting'))
            ->line(__('members.mail.line', ['inviter' => $this->inviterName, 'company' => $this->companyName]))
            ->action(__('members.mail.action'), $this->acceptUrl)
            ->line(trans_choice('members.mail.expires', $this->expiresInDays, ['count' => $this->expiresInDays]))
            ->line(__('members.mail.ignore'));
    }
}
