<?php

namespace Tests\Feature;

use App\Actions\Billing\CancelSubscription;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class CancellationTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public function test_cancel_at_period_end_keeps_the_paid_period_and_stops_afterwards(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        $this->freeze('2026-03-10 12:00:00');
        app(CancelSubscription::class)->handle($subscription, CancelSubscription::AT_PERIOD_END);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertTrue($subscription->cancel_at_period_end);

        // The invoice for the period already paid for is untouched.
        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(3000, $invoice->total_cents);

        $this->at('2026-03-31 23:59:59');
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);

        $this->at('2026-04-01 12:00:00');
        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Canceled, $subscription->status);
        $this->assertSame('2026-04-01 12:00:00', $subscription->ended_at->toDateTimeString());
        $this->assertSame(1, Invoice::count(), 'no invoice for the period after the cancellation');

        $this->at('2026-06-01 12:00:00');
        $this->assertSame(1, Invoice::count());
    }

    public function test_cancel_at_period_end_during_a_trial_never_bills(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Pro', 5000, 'month', 14));
        app(CancelSubscription::class)->handle($subscription, CancelSubscription::AT_PERIOD_END);

        $this->at('2026-03-15 12:00:00');

        $this->assertSame(SubscriptionStatus::Canceled, $subscription->fresh()->status);
        $this->assertSame(0, Invoice::count());
    }

    public function test_cancel_now_stops_billing_immediately(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        $this->freeze('2026-03-10 12:00:00');
        app(CancelSubscription::class)->handle($subscription, CancelSubscription::NOW);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Canceled, $subscription->status);
        $this->assertSame('2026-03-10 12:00:00', $subscription->ended_at->toDateTimeString());
        $this->assertSame(InvoiceStatus::Paid, Invoice::sole()->status, 'paid invoices are not refunded or voided');

        $this->at('2026-05-01 12:00:00');
        $this->assertSame(1, Invoice::count());
    }

    public function test_cancel_now_voids_unpaid_invoices_and_stops_dunning(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000), 'tok_declined');
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);

        app(CancelSubscription::class)->handle($subscription, CancelSubscription::NOW);

        $this->assertSame(InvoiceStatus::Void, Invoice::sole()->status);
        $this->assertNull($subscription->fresh()->next_retry_at);

        $this->at('2026-03-20 12:00:00');
        $this->assertDatabaseCount('payment_attempts', 1);
    }

    public function test_a_scheduled_cancellation_can_be_withdrawn(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        $action = app(CancelSubscription::class);
        $action->handle($subscription, CancelSubscription::AT_PERIOD_END);
        $action->resume($subscription);

        $this->at('2026-04-01 12:00:00');

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
        $this->assertSame(2, Invoice::count());
    }

    public function test_canceling_twice_or_after_the_end_is_refused(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        $action = app(CancelSubscription::class);

        $action->handle($subscription, CancelSubscription::AT_PERIOD_END);
        try {
            $action->handle($subscription, CancelSubscription::AT_PERIOD_END);
            $this->fail('A second scheduled cancellation should be refused.');
        } catch (BillingException) {
        }

        $action->handle($subscription, CancelSubscription::NOW);
        $this->expectException(BillingException::class);
        $action->handle($subscription, CancelSubscription::NOW);
    }

    public function test_resume_without_a_scheduled_cancellation_is_refused(): void
    {
        $subscription = $this->subscribe(null, $this->plan());

        $this->expectException(BillingException::class);
        app(CancelSubscription::class)->resume($subscription);
    }
}
