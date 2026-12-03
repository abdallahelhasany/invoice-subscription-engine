<?php

namespace App\Services\Billing;

use App\Contracts\PaymentGateway;
use App\Support\PaymentResult;

/**
 * Stands in for a real processor. The token decides the outcome, so a demo or a test can
 * reproduce a decline on demand. No network, no money.
 */
class SimulatedPaymentGateway implements PaymentGateway
{
    public function charge(string $paymentToken, int $amountCents, string $currency, string $reference): PaymentResult
    {
        return match ($paymentToken) {
            'tok_declined' => PaymentResult::failure('Card declined'),
            'tok_insufficient_funds' => PaymentResult::failure('Insufficient funds'),
            'tok_visa' => PaymentResult::success(),
            default => PaymentResult::failure('Unknown payment method'),
        };
    }
}
