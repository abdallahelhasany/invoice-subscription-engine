<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PaymentFailedMail extends Mailable
{
    public function __construct(
        public Subscription $subscription,
        public Invoice $invoice,
        public ?CarbonInterface $nextRetryAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Payment failed for invoice '.$this->invoice->number);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payment-failed');
    }
}
