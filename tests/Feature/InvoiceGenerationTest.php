<?php

namespace Tests\Feature;

use App\Actions\Billing\CancelSubscription;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Invoice;
use App\Services\Billing\InvoiceIssuer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class InvoiceGenerationTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public function test_a_trial_produces_no_invoice_until_it_ends(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Pro', 5000, 'month', 14));

        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame(0, Invoice::count());

        $this->at('2026-03-14 11:59:59');

        $this->assertSame(0, Invoice::count());
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->fresh()->status);
    }

    public function test_the_first_invoice_is_issued_when_the_trial_ends(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Pro', 5000, 'month', 14));

        $this->at('2026-03-15 12:00:00');

        $invoice = Invoice::sole();
        $this->assertSame('INV-000001', $invoice->number);
        $this->assertSame(InvoiceType::Cycle, $invoice->type);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(5000, $invoice->total_cents);
        $this->assertSame('2026-03-15 12:00:00', $invoice->period_start->toDateTimeString());
        $this->assertSame('2026-04-15 12:00:00', $invoice->period_end->toDateTimeString());

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-04-15 12:00:00', $subscription->current_period_end->toDateTimeString());
    }

    public function test_a_subscription_without_trial_is_invoiced_and_charged_immediately(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-04-01 12:00:00', $subscription->current_period_end->toDateTimeString());
        $this->assertDatabaseHas('payment_attempts', ['invoice_id' => $invoice->id, 'status' => 'succeeded', 'amount_cents' => 3000]);
    }

    public function test_running_the_generator_twice_does_not_duplicate_an_invoice(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $this->subscribe(null, $this->plan('Basic', 3000));

        $this->freeze('2026-04-01 12:00:00');
        $this->runBilling();
        $this->runBilling();
        $this->artisan('billing:generate-invoices')->assertSuccessful();

        $this->assertSame(2, Invoice::count());
        $this->assertSame(['INV-000001', 'INV-000002'], Invoice::orderBy('id')->pluck('number')->all());
        $this->assertSame(1, Invoice::where('period_start', '2026-04-01 12:00:00')->count());
    }

    public function test_an_invoice_that_already_exists_for_the_period_is_reused_not_duplicated(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        // Simulates a run that issued the invoice and died before moving the period forward.
        $this->freeze('2026-04-01 12:00:00');
        $existing = app(InvoiceIssuer::class)->issue(
            $subscription->fresh(), InvoiceType::Cycle,
            Carbon::parse('2026-04-01 12:00:00'), Carbon::parse('2026-05-01 12:00:00'),
            [['Basic', 3000]],
        );

        $this->runBilling();

        $this->assertSame(2, Invoice::count());
        $this->assertSame(InvoiceStatus::Paid, $existing->fresh()->status);
        $this->assertSame(1, $existing->attempts()->count());
        $this->assertSame('2026-05-01 12:00:00', $subscription->fresh()->current_period_end->toDateTimeString());
    }

    public function test_the_database_itself_refuses_a_second_cycle_invoice_for_a_period(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $this->subscribe(null, $this->plan('Basic', 3000));
        $invoice = Invoice::sole();

        $this->expectException(UniqueConstraintViolationException::class);
        Invoice::create($invoice->replicate(['number'])->fill(['number' => 'INV-999999'])->getAttributes());
    }

    public function test_invoice_numbers_are_sequential_across_subscriptions(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $plan = $this->plan('Basic', 3000);
        foreach (range(1, 3) as $_) {
            $this->subscribe(null, $plan);
        }

        $this->assertSame(['INV-000001', 'INV-000002', 'INV-000003'], Invoice::orderBy('id')->pluck('number')->all());
    }

    public function test_missed_periods_are_caught_up_one_invoice_each(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        $this->at('2026-06-10 12:00:00');

        $starts = Invoice::orderBy('period_start')->pluck('period_start')->map->toDateString()->all();
        $this->assertSame(['2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01'], $starts);
        $this->assertSame('2026-07-01', $subscription->fresh()->current_period_end->toDateString());
    }

    public function test_the_billing_day_is_stable_across_short_months(): void
    {
        $this->freeze('2026-01-31 10:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        $this->assertSame('2026-02-28', $subscription->current_period_end->toDateString());

        $this->at('2026-02-28 10:00:00');
        $this->assertSame('2026-03-31', $subscription->fresh()->current_period_end->toDateString());

        $this->at('2026-03-31 10:00:00');
        $this->assertSame('2026-04-30', $subscription->fresh()->current_period_end->toDateString());
    }

    public function test_yearly_plans_bill_once_a_year(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 30000, 'year'));

        $this->at('2027-02-28 12:00:00');
        $this->assertSame(1, Invoice::count());

        $this->at('2027-03-01 12:00:00');
        $this->assertSame(2, Invoice::count());
        $this->assertSame('2028-03-01', $subscription->fresh()->current_period_end->toDateString());
    }

    public function test_a_free_trial_is_offered_once_per_customer(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $user = $this->customer();
        $plan = $this->plan('Pro', 5000, 'month', 14);

        $first = $this->subscribe($user, $plan);
        $this->assertSame(SubscriptionStatus::Trialing, $first->status);

        app(CancelSubscription::class)->handle($first, 'now');
        $second = $this->subscribe($user, $plan);

        $this->assertSame(SubscriptionStatus::Active, $second->status);
        $this->assertSame(1, Invoice::where('subscription_id', $second->id)->count());
    }

    public function test_one_live_subscription_per_customer(): void
    {
        $user = $this->customer();
        $plan = $this->plan();
        $this->subscribe($user, $plan);

        $this->expectException(BillingException::class);
        $this->subscribe($user, $plan);
    }

    public function test_zero_total_invoices_are_marked_paid_without_a_payment_attempt(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $plan = $this->plan('Free-ish', 0);
        $this->subscribe(null, $plan);

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(0, $invoice->attempts()->count());
    }
}
