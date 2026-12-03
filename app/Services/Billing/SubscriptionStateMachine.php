<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Exceptions\IllegalSubscriptionTransition;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;

/**
 * The only place a subscription's status changes. Every move is checked against
 * SubscriptionStatus::allowedTransitions() and written to the event log.
 */
class SubscriptionStateMachine
{
    public function transition(Subscription $subscription, SubscriptionStatus $to, ?string $note = null): void
    {
        $from = $subscription->status;

        if (! $from->canTransitionTo($to)) {
            throw IllegalSubscriptionTransition::between($from, $to);
        }

        $subscription->status = $to;
        $subscription->save();

        SubscriptionEvent::create([
            'subscription_id' => $subscription->id,
            'type' => 'status_changed',
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }

    public function record(Subscription $subscription, string $type, ?string $note = null): void
    {
        SubscriptionEvent::create([
            'subscription_id' => $subscription->id,
            'type' => $type,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }
}
