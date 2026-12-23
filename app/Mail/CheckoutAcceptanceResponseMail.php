<?php

namespace App\Mail;

use App\Models\CheckoutAcceptance;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CheckoutAcceptanceResponseMail extends BaseMailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public CheckoutAcceptance $acceptance,
        public User $recipient,
        public bool $wasAccepted,
    ) {
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $subject = $this->wasAccepted
            ? trans('mail.initiated_accepted')
            : trans('mail.initiated_declined');

        return new Envelope(
            subject: $subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.markdown.checkout-acceptance-response',
            with: [
                'assignedTo' => $this->acceptance->assignedTo,
                'introduction' => $this->introduction(),
                'item' => $this->acceptance->checkoutable,
                'note' => $this->acceptance->note,
                'recipient' => $this->recipient,
            ]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    private function introduction(): string
    {
        return $this->wasAccepted
            ? trans('mail.following_accepted')
            : trans('mail.following_declined');
    }
}
