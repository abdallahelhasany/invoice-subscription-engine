<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SubscriptionStatus;
use App\Mail\PaymentFailedMail;
use App\Models\Invoice;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Walks subscriptions through their billing cycle: trial end, renewal, period-end cancellation
 * and the first failed payment that starts dunning.
 */
class BillingCycleService
{
    public function __construct(
        private SubscriptionStateMachine $machine,
        private InvoiceIssuer $issuer,
        private PaymentCollector $collector,
    ) {}

    /**
     * Process every subscription whose period has ended. Safe to run any number of times:
     * a period that already has an invoice is never invoiced again.
     *
     * @return array{processed: int, failed: int}
     */
    public function renewDue(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $processed = 0;
        $failed = 0;

        $ids = Subscription::query()
            ->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value])
            ->where('current_period_end', '<=', $now)
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            try {
                DB::transaction(fn () => $this->renewSubscription($id, $now));
                $processed++;
            } catch (Throwable $e) {
                $failed++;
                Log::error('Renewal failed for subscription '.$id.': '.$e->getMessage());
            }
        }

        return ['processed' => $processed, 'failed' => $failed];
    }

    private function renewSubscription(int $id, CarbonInterface $now): void
    {
        $subscription = Subscription::with('plan', 'user')->lockForUpdate()->findOrFail($id);

        for ($i = 0; $i < config('billing.max_catch_up_periods'); $i++) {
            if (! $subscription->isChargeable() || $subscription->current_period_end->greaterThan($now)) {
                return;
            }

            $this->advancePeriod($subscription);
        }
    }

    private function advancePeriod(Subscription $subscription): void
    {
        $start = $subscription->current_period_end;

        if ($subscription->cancel_at_period_end) {
            $subscription->ended_at = $start;
            $subscription->next_retry_at = null;
            $this->machine->transition($subscription, SubscriptionStatus::Canceled, 'Canceled at the end of the period');

            return;
        }

        $plan = $subscription->plan;
        $end = $plan->interval->periodEnd($start, $subscription->billing_anchor_at);

        $invoice = $this->issuer->issue($subscription, InvoiceType::Cycle, $start, $end, [
            [$plan->name.' ('.strtolower($plan->interval->label()).'), '.$start->format('M j, Y').' to '.$end->format('M j, Y'), $plan->price_cents],
        ]);

        $subscription->current_period_start = $start;
        $subscription->current_period_end = $end;
        $subscription->renewal_reminded_for = null;
        $subscription->save();

        $this->settle($subscription, $invoice);
    }

    /**
     * Collect an invoice that was just issued and move the subscription to match the outcome:
     * paid keeps or makes it active, a failure makes it past_due and starts the dunning ladder.
     */
    public function settle(Subscription $subscription, Invoice $invoice): void
    {
        if ($invoice->status === InvoiceStatus::Open && $invoice->attempts()->doesntExist()) {
            $this->collector->collect($invoice, $subscription);
            $invoice->refresh();
        }

        if ($invoice->status === InvoiceStatus::Paid) {
            if ($subscription->status === SubscriptionStatus::Trialing) {
                $this->machine->transition($subscription, SubscriptionStatus::Active, 'Trial ended and the first invoice was paid');
            }

            return;
        }

        $retryDays = config('billing.dunning_retry_days');
        $subscription->dunning_started_at = now();
        $subscription->dunning_attempts = 0;
        $subscription->next_retry_at = now()->addDays($retryDays[0]);
        $this->machine->transition($subscription, SubscriptionStatus::PastDue, 'Payment failed for '.$invoice->number);

        Mail::to($subscription->user)->send(new PaymentFailedMail($subscription, $invoice, $subscription->next_retry_at));
    }
}
