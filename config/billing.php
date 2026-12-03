<?php

return [
    'currency' => 'USD',

    'invoice_prefix' => 'INV-',

    // Days before a renewal (or trial end) at which the customer is reminded, once per period.
    'reminder_days_before_renewal' => 3,

    // Dunning ladder: retries happen this many days after the first failed payment.
    // After the last retry fails the subscription expires.
    'dunning_retry_days' => [1, 3, 7],

    // Hard guard so a long outage cannot make one run loop forever.
    'max_catch_up_periods' => 24,

    // Payment outcomes are simulated. The token stored on a subscription decides the result.
    'simulated_cards' => [
        'tok_visa' => 'Visa ending 4242 (always succeeds)',
        'tok_declined' => 'Card ending 0002 (always declined)',
        'tok_insufficient_funds' => 'Card ending 9995 (insufficient funds)',
    ],
];
