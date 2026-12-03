<?php

namespace App\Mail;

use App\Models\Subscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RenewalReminderMail extends Mailable
{
    public function __construct(public Subscription $subscription) {}

    public function envelope(): Envelope
    {
        $trial = $this->subscription->status->value === 'trialing';

        return new Envelope(subject: $trial ? 'Your trial ends soon' : 'Your subscription renews soon');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.renewal-reminder');
    }
}
