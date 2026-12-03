<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Support\Facades\DB;

class CancelSubscription
{
    public const AT_PERIOD_END = 'period_end';

    public const NOW = 'now';

    public function __construct(private SubscriptionStateMachine $machine) {}

    /**
     * period_end: keep service until the period already invoiced runs out, then stop. Nothing already
     *             billed is touched and no new invoice is issued afterwards.
     * now:        end service immediately, void unpaid invoices and stop all billing. Paid invoices
     *             stay as they are, there are no refunds.
     */
    public function handle(Subscription $subscription, string $mode): Subscription
    {
        return DB::transaction(function () use ($subscription, $mode) {
            $subscription = Subscription::lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->isTerminal()) {
                throw new BillingException('This subscription has already ended.');
            }

            if ($mode === self::NOW) {
                $subscription->invoices()->where('status', InvoiceStatus::Open->value)->update([
                    'status' => InvoiceStatus::Void->value,
                    'voided_at' => now(),
                ]);
                $subscription->fill([
                    'canceled_at' => now(),
                    'ended_at' => now(),
                    'next_retry_at' => null,
                    'cancel_at_period_end' => false,
                ]);
                $this->machine->transition($subscription, SubscriptionStatus::Canceled, 'Canceled immediately');

                return $subscription;
            }

            if ($subscription->cancel_at_period_end) {
                throw new BillingException('Cancellation is already scheduled for the end of the period.');
            }

            $subscription->fill(['cancel_at_period_end' => true, 'canceled_at' => now()])->save();
            $this->machine->record($subscription, 'cancel_scheduled', 'Ends '.$subscription->current_period_end->format('M j, Y'));

            return $subscription;
        });
    }

    public function resume(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription) {
            $subscription = Subscription::lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->isTerminal() || ! $subscription->cancel_at_period_end) {
                throw new BillingException('There is no scheduled cancellation to undo.');
            }

            $subscription->fill(['cancel_at_period_end' => false, 'canceled_at' => null])->save();
            $this->machine->record($subscription, 'cancel_resumed', 'Scheduled cancellation withdrawn');

            return $subscription;
        });
    }
}
