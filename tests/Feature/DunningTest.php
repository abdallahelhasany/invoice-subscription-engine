<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Mail\PaymentFailedMail;
use App\Mail\SubscriptionExpiredMail;
use App\Models\Invoice;
use App\Services\Billing\DunningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class DunningTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    /** Subscribed on Mar 1 with a good card, which fails at the Apr 1 renewal. */
    private function failingRenewal()
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        $subscription->update(['payment_token' => 'tok_declined']);

        $this->at('2026-04-01 12:00:00');

        return $subscription->fresh();
    }

    public function test_a_failed_renewal_makes_the_subscription_past_due_and_schedules_the_first_retry(): void
    {
        Mail::fake();
        $subscription = $this->failingRenewal();

        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertSame(InvoiceStatus::Open, Invoice::where('period_start', '2026-04-01 12:00:00')->sole()->status);
        $this->assertSame('2026-04-02 12:00:00', $subscription->next_retry_at->toDateTimeString());
        $this->assertDatabaseHas('payment_attempts', ['status' => 'failed', 'failure_reason' => 'Card declined']);
        Mail::assertSent(PaymentFailedMail::class, 1);
    }

    public function test_nothing_is_retried_before_its_day_and_no_new_invoice_appears_meanwhile(): void
    {
        $this->failingRenewal();

        $this->at('2026-04-02 11:00:00');

        $this->assertDatabaseCount('payment_attempts', 2);
        $this->assertSame(2, Invoice::count());
    }

    public function test_the_ladder_retries_on_schedule_then_expires_after_the_last_attempt(): void
    {
        Mail::fake();
        $subscription = $this->failingRenewal();
        $invoice = Invoice::where('period_start', '2026-04-01 12:00:00')->sole();

        $this->at('2026-04-02 12:00:00');
        $subscription->refresh();
        $this->assertSame(1, $subscription->dunning_attempts);
        $this->assertSame('2026-04-04 12:00:00', $subscription->next_retry_at->toDateTimeString());

        $this->at('2026-04-04 12:00:00');
        $subscription->refresh();
        $this->assertSame(2, $subscription->dunning_attempts);
        $this->assertSame('2026-04-08 12:00:00', $subscription->next_retry_at->toDateTimeString());
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);

        $this->at('2026-04-08 12:00:00');
        $subscription->refresh();

        $this->assertSame(SubscriptionStatus::Expired, $subscription->status);
        $this->assertSame('2026-04-08 12:00:00', $subscription->ended_at->toDateTimeString());
        $this->assertNull($subscription->next_retry_at);
        $this->assertSame(InvoiceStatus::Uncollectible, $invoice->fresh()->status);
        $this->assertSame(4, $invoice->attempts()->count(), 'the original failure plus three retries');
        Mail::assertSent(SubscriptionExpiredMail::class, 1);
        Mail::assertSent(PaymentFailedMail::class, 3);

        $this->at('2026-05-20 12:00:00');
        $this->assertSame(2, Invoice::count(), 'an expired subscription is never billed again');
    }

    public function test_a_retry_that_succeeds_recovers_the_subscription(): void
    {
        $subscription = $this->failingRenewal();
        $subscription->update(['payment_token' => 'tok_visa']);

        $this->at('2026-04-02 12:00:00');

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNull($subscription->next_retry_at);
        $this->assertNull($subscription->dunning_started_at);
        $this->assertSame(0, $subscription->dunning_attempts);
        $this->assertSame(InvoiceStatus::Paid, Invoice::where('period_start', '2026-04-01 12:00:00')->sole()->status);

        // Billing carries on from the already advanced period.
        $this->at('2026-05-01 12:00:00');
        $this->assertSame(3, Invoice::count());
    }

    public function test_a_customer_retry_that_fails_does_not_use_up_the_ladder(): void
    {
        $subscription = $this->failingRenewal();

        $this->assertSame('failed', app(DunningService::class)->retryNow($subscription));

        $subscription->refresh();
        $this->assertSame(0, $subscription->dunning_attempts);
        $this->assertSame('2026-04-02 12:00:00', $subscription->next_retry_at->toDateTimeString());
        $this->assertSame(2, Invoice::where('period_start', '2026-04-01 12:00:00')->sole()->attempts()->count());
    }

    public function test_a_customer_retry_with_a_new_card_recovers_immediately(): void
    {
        $subscription = $this->failingRenewal();
        $subscription->update(['payment_token' => 'tok_visa']);

        $this->assertSame('recovered', app(DunningService::class)->retryNow($subscription));
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_a_failed_trial_conversion_is_past_due_too(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Pro', 5000, 'month', 14), 'tok_insufficient_funds');

        $this->at('2026-03-15 12:00:00');

        $this->assertSame(SubscriptionStatus::PastDue, $subscription->fresh()->status);
        $this->assertDatabaseHas('payment_attempts', ['failure_reason' => 'Insufficient funds']);
    }

    public function test_a_failed_first_payment_without_trial_is_past_due_from_the_start(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000), 'tok_declined');

        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertSame('2026-03-02 12:00:00', $subscription->next_retry_at->toDateTimeString());
    }
}
