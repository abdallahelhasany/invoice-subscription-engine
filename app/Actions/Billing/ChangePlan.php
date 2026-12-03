<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\InvoiceIssuer;
use App\Services\Billing\PaymentCollector;
use App\Services\Billing\ProrationCalculator;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Support\Facades\DB;

class ChangePlan
{
    public function __construct(
        private SubscriptionStateMachine $machine,
        private ProrationCalculator $proration,
        private InvoiceIssuer $issuer,
        private PaymentCollector $collector,
    ) {}

    /**
     * Same interval: keep the period, credit the unused part of the old plan and charge the rest of
     * the period on the new one. Different interval: credit the unused part and start a fresh period
     * now at the new plan's full price. A trial just swaps the plan. If the card is declined the
     * whole change is rolled back and the customer stays on the old plan.
     */
    public function handle(Subscription $subscription, Plan $newPlan): ?Invoice
    {
        return DB::transaction(function () use ($subscription, $newPlan) {
            $subscription = Subscription::with('plan')->lockForUpdate()->findOrFail($subscription->id);
            $old = $subscription->plan;

            if (! $newPlan->is_active) {
                throw new BillingException('That plan is no longer available.');
            }
            if ($subscription->status === SubscriptionStatus::PastDue) {
                throw new BillingException('Settle the unpaid invoice before changing plan.');
            }
            if (! $subscription->isChargeable()) {
                throw new BillingException('This subscription has ended and cannot change plan.');
            }
            if ($old->id === $newPlan->id) {
                throw new BillingException('You are already on that plan.');
            }

            $now = now();
            $invoice = null;

            if ($subscription->status === SubscriptionStatus::Trialing) {
                $subscription->plan_id = $newPlan->id;
                $subscription->save();
            } elseif ($old->interval === $newPlan->interval) {
                $quote = $this->proration->sameInterval($subscription, $newPlan, $now);
                $percent = number_format($quote['remaining'] / $quote['total'] * 100, 1);

                $invoice = $this->issuer->issue($subscription, InvoiceType::Proration, $now, $subscription->current_period_end, [
                    ["Unused time on {$old->name} ({$percent}% of the period left)", -$quote['credit']],
                    ["Remaining time on {$newPlan->name}", $quote['charge']],
                ]);
                $subscription->plan_id = $newPlan->id;
                $subscription->save();
            } else {
                $credit = $this->proration->unusedCredit($subscription, $now);
                $end = $newPlan->interval->periodEnd($now, $now);

                $invoice = $this->issuer->issue($subscription, InvoiceType::PlanChange, $now, $end, [
                    ["Unused time on {$old->name}", -$credit],
                    ["{$newPlan->name} ({$newPlan->interval->label()}), ".$now->format('M j, Y').' to '.$end->format('M j, Y'), $newPlan->price_cents],
                ]);
                $subscription->fill([
                    'plan_id' => $newPlan->id,
                    'billing_anchor_at' => $now,
                    'current_period_start' => $now,
                    'current_period_end' => $end,
                    'renewal_reminded_for' => null,
                ])->save();
            }

            if ($invoice && $invoice->status === InvoiceStatus::Open) {
                $attempt = $this->collector->collect($invoice, $subscription);
                if (! $attempt->succeeded()) {
                    throw new BillingException('The payment for this change was declined ('.$attempt->failure_reason.'). Your plan was not changed.');
                }
                $invoice->refresh();
            }

            $this->machine->record($subscription, 'plan_changed', "{$old->name} to {$newPlan->name}");

            return $invoice;
        });
    }
}
