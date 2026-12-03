<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

class SubscriptionPolicy
{
    /** Owners and admins can look. */
    public function view(User $user, Subscription $subscription): bool
    {
        return $user->isAdmin() || $subscription->user_id === $user->id;
    }

    /** Changing plan, canceling, payment method: the customer's own decision. */
    public function manage(User $user, Subscription $subscription): bool
    {
        return $subscription->user_id === $user->id;
    }
}
