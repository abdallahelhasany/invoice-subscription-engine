<?php

namespace App\Services\Billing;

use App\Contracts\PaymentGateway;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Models\Subscription;

class PaymentCollector
{
    public function __construct(private PaymentGateway $gateway) {}

    /** Charge an open invoice once, record the attempt and mark the invoice paid on success. */
    public function collect(Invoice $invoice, Subscription $subscription): PaymentAttempt
    {
        $result = $this->gateway->charge(
            $subscription->payment_token,
            $invoice->total_cents,
            $invoice->currency,
            $invoice->number,
        );

        $attempt = PaymentAttempt::create([
            'invoice_id' => $invoice->id,
            'attempt_number' => $invoice->attempts()->count() + 1,
            'status' => $result->succeeded ? 'succeeded' : 'failed',
            'amount_cents' => $invoice->total_cents,
            'failure_reason' => $result->failureReason,
            'attempted_at' => now(),
        ]);

        if ($result->succeeded) {
            $invoice->forceFill(['status' => InvoiceStatus::Paid, 'paid_at' => now()])->save();
        }

        return $attempt;
    }
}
