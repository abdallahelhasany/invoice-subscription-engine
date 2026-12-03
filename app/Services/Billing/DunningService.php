<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Mail\PaymentFailedMail;
use App\Mail\SubscriptionExpiredMail;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The dunning ladder. The first failure is recorded by BillingCycleService. Each retry then happens
 * on its configured day after that failure. When the last retry fails, the subscription expires
 * and its unpaid invoices become uncollectible.
 */
class DunningService
{
    public function __construct(
        private SubscriptionStateMachine $machine,
        private PaymentCollector $collector,
    ) {}

    /** @return array{retried: int, recovered: int, expired: int} */
    public function runDue(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $summary = ['retried' => 0, 'recovered' => 0, 'expired' => 0];

        $ids = Subscription::query()
            ->where('status', SubscriptionStatus::PastDue->value)
            ->where('next_retry_at', '<=', $now)
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            try {
                $outcome = DB::transaction(fn () => $this->retry($id, scheduled: true));
                $summary['retried']++;
                if ($outcome !== null) {
                    $summary[$outcome]++;
                }
            } catch (Throwable $e) {
                Log::error('Dunning retry failed for subscription '.$id.': '.$e->getMessage());
            }
        }

        return $summary;
    }

    /**
     * Customer-triggered retry (for example after updating the card). A failure here is recorded
     * but does not consume a step of the ladder.
     *
     * @return 'recovered'|'failed'
     */
    public function retryNow(Subscription $subscription): string
    {
        return DB::transaction(fn () => $this->retry($subscription->id, scheduled: false)) === 'recovered' ? 'recovered' : 'failed';
    }

    /** @return 'recovered'|'expired'|null null when the retry failed and the ladder continues */
    private function retry(int $id, bool $scheduled): ?string
    {
        $subscription = Subscription::with('user', 'plan')->lockForUpdate()->findOrFail($id);

        if ($subscription->status !== SubscriptionStatus::PastDue) {
            return null;
        }

        $openInvoices = $subscription->invoices()->where('status', InvoiceStatus::Open->value)->orderBy('period_start')->get();

        foreach ($openInvoices as $invoice) {
            $attempt = $this->collector->collect($invoice, $subscription);

            if (! $attempt->succeeded()) {
                return $scheduled ? $this->afterFailedRetry($subscription, $invoice) : null;
            }
        }

        $subscription->dunning_started_at = null;
        $subscription->dunning_attempts = 0;
        $subscription->next_retry_at = null;
        $this->machine->transition($subscription, SubscriptionStatus::Active, 'Payment recovered');
        $this->machine->record($subscription, 'payment_recovered', 'All open invoices are paid.');

        return 'recovered';
    }

    private function afterFailedRetry(Subscription $subscription, $invoice): ?string
    {
        $ladder = config('billing.dunning_retry_days');
        $subscription->dunning_attempts++;

        if ($subscription->dunning_attempts >= count($ladder)) {
            $this->expire($subscription);

            return 'expired';
        }

        $subscription->next_retry_at = $subscription->dunning_started_at->copy()->addDays($ladder[$subscription->dunning_attempts]);
        $subscription->save();
        $this->machine->record($subscription, 'payment_retry_failed', 'Retry '.$subscription->dunning_attempts.' of '.count($ladder).' failed.');

        Mail::to($subscription->user)->send(new PaymentFailedMail($subscription, $invoice, $subscription->next_retry_at));

        return null;
    }

    private function expire(Subscription $subscription): void
    {
        $subscription->invoices()->where('status', InvoiceStatus::Open->value)->update(['status' => InvoiceStatus::Uncollectible->value]);

        $subscription->ended_at = now();
        $subscription->next_retry_at = null;
        $this->machine->transition($subscription, SubscriptionStatus::Expired, 'Every payment retry failed');

        Mail::to($subscription->user)->send(new SubscriptionExpiredMail($subscription));
    }
}
