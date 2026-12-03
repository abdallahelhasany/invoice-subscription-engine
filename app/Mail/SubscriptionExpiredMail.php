<?php

namespace App\Mail;

use App\Models\Subscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SubscriptionExpiredMail extends Mailable
{
    public function __construct(public Subscription $subscription) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your subscription has expired');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.subscription-expired');
    }
}
