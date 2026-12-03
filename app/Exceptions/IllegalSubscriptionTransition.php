<?php

namespace App\Exceptions;

use App\Enums\SubscriptionStatus;
use DomainException;

class IllegalSubscriptionTransition extends DomainException
{
    public static function between(SubscriptionStatus $from, SubscriptionStatus $to): self
    {
        return new self("A {$from->value} subscription cannot become {$to->value}.");
    }
}
