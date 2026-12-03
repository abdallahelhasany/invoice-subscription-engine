<?php

namespace App\Contracts;

use App\Support\PaymentResult;

interface PaymentGateway
{
    public function charge(string $paymentToken, int $amountCents, string $currency, string $reference): PaymentResult;
}
