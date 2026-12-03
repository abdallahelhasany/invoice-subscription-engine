<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceType;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingCycleService;
use App\Services\Billing\InvoiceIssuer;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Support\Facades\DB;

class SubscribeToPlan
{
    public function __construct(
        private SubscriptionStateMachine $machine,
        private InvoiceIssuer $issuer,
        private BillingCycleService $cycle,
    ) {}

    public function handle(User $user, Plan $plan, string $paymentToken): Subscription
    {
        return DB::transaction(function () use ($user, $plan, $paymentToken) {
            User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $plan->is_active) {
                throw new BillingException('That plan is no longer available.');
            }

            if ($user->currentSubscription()) {
                throw new BillingException('You already have a subscription. Change or cancel it instead.');
            }

            // A free trial is a one-time offer per customer.
            $trial = $plan->trial_days > 0 && ! $user->subscriptions()->whereNotNull('trial_ends_at')->exists();
            $now = now();
            $trialEnd = $trial ? $now->copy()->addDays($plan->trial_days) : null;
            $periodEnd = $trial ? $trialEnd : $plan->interval->periodEnd($now, $now);

            $subscription = Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => $trial ? SubscriptionStatus::Trialing : SubscriptionStatus::Active,
                'payment_token' => $paymentToken,
                'trial_ends_at' => $trialEnd,
                'billing_anchor_at' => $trial ? $trialEnd : $now,
                'current_period_start' => $now,
                'current_period_end' => $periodEnd,
                'credit_cents' => 0,
                'dunning_attempts' => 0,
            ]);
            $subscription->setRelation('plan', $plan);
            $subscription->setRelation('user', $user);

            $this->machine->record($subscription, 'subscribed', $trial
                ? $plan->name.' with a '.$plan->trial_days.'-day trial, no invoice until '.$trialEnd->format('M j, Y')
                : $plan->name.', first period starts now');

            if (! $trial) {
                $invoice = $this->issuer->issue($subscription, InvoiceType::Cycle, $now, $periodEnd, [
                    [$plan->name.' ('.strtolower($plan->interval->label()).'), '.$now->format('M j, Y').' to '.$periodEnd->format('M j, Y'), $plan->price_cents],
                ]);
                $this->cycle->settle($subscription, $invoice);
            }

            return $subscription->refresh();
        });
    }
}
