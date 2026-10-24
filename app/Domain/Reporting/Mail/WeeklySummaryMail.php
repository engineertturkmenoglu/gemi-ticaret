<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The owner's Monday letter. Built from one company's weekly summary; money appears only when the recipient may see
 * money, so the same summary can go to an executive with finance rights and one without.
 */
final class WeeklySummaryMail extends Mailable
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $summary  from WeeklySummaryReport
     */
    public function __construct(
        public readonly array $summary,
        public readonly string $recipientName,
        public readonly bool $showMoney,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('weekly.subject', [
            'company' => $this->summary['company']->name,
            'from' => $this->summary['from']->locale(app()->getLocale())->isoFormat('D MMM'),
            'to' => $this->summary['to']->locale(app()->getLocale())->isoFormat('D MMM YYYY'),
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.weekly-summary');
    }
}
