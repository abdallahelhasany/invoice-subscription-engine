<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Mail\RenewalReminderMail;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class RenewalReminderService
{
    public function __construct(private SubscriptionStateMachine $machine) {}

    /**
     * Remind customers whose renewal (or trial end) falls inside the reminder window.
     * Each period is reminded about once: the period end we reminded for is stored on the subscription.
     * Subscriptions set to cancel at period end have nothing to renew and get no reminder.
     */
    public function sendDue(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $horizon = $now->copy()->addDays(config('billing.reminder_days_before_renewal'));
        $sent = 0;

        $ids = Subscription::query()
            ->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value])
            ->where('cancel_at_period_end', false)
            ->where('current_period_end', '>', $now)
            ->where('current_period_end', '<=', $horizon)
            ->pluck('id');

        foreach ($ids as $id) {
            $sent += DB::transaction(function () use ($id, $now, $horizon) {
                $subscription = Subscription::with('user', 'plan')->lockForUpdate()->find($id);

                $due = $subscription
                    && $subscription->isChargeable()
                    && ! $subscription->cancel_at_period_end
                    && $subscription->current_period_end->greaterThan($now)
                    && $subscription->current_period_end->lessThanOrEqualTo($horizon)
                    && ($subscription->renewal_reminded_for === null
                        || ! $subscription->current_period_end->equalTo($subscription->renewal_reminded_for));

                if (! $due) {
                    return 0;
                }

                Mail::to($subscription->user)->send(new RenewalReminderMail($subscription));
                $subscription->renewal_reminded_for = $subscription->current_period_end;
                $subscription->save();
                $this->machine->record($subscription, 'reminder_sent', 'Renewal reminder for '.$subscription->current_period_end->format('M j, Y'));

                return 1;
            });
        }

        return $sent;
    }
}
