<?php

namespace Tests\Feature;

use App\Actions\Billing\ChangePlan;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class ProrationTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public function test_upgrade_mid_cycle_charges_the_difference_for_the_rest_of_the_period(): void
    {
        // March has 31 days. Half way through: 15.5 days left of 31.
        $this->freeze('2026-03-01 00:00:00');
        $basic = $this->plan('Basic', 3000);
        $pro = $this->plan('Pro', 6000);
        $subscription = $this->subscribe(null, $basic);

        $this->freeze('2026-03-16 12:00:00');
        $invoice = app(ChangePlan::class)->handle($subscription, $pro);

        $this->assertSame(InvoiceType::Proration, $invoice->type);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame([-1500, 3000], $invoice->lines->pluck('amount_cents')->all());
        $this->assertSame(1500, $invoice->total_cents);

        $subscription->refresh();
        $this->assertSame($pro->id, $subscription->plan_id);
        $this->assertSame('2026-04-01 00:00:00', $subscription->current_period_end->toDateTimeString());

        // The next renewal is at the new plan's full price.
        $this->at('2026-04-01 00:00:00');
        $this->assertSame(6000, Invoice::where('type', 'cycle')->orderByDesc('id')->first()->total_cents);
    }

    public function test_downgrade_mid_cycle_becomes_credit_applied_to_the_next_invoice(): void
    {
        $this->freeze('2026-03-01 00:00:00');
        $basic = $this->plan('Basic', 3000);
        $pro = $this->plan('Pro', 6000);
        $subscription = $this->subscribe(null, $pro);

        $this->freeze('2026-03-16 12:00:00');
        $invoice = app(ChangePlan::class)->handle($subscription, $basic);

        $this->assertSame(0, $invoice->total_cents);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(0, $invoice->attempts()->count());
        $this->assertSame(1500, $subscription->fresh()->credit_cents, 'credit 3000, charge 1500, so 1500 is carried');

        $this->at('2026-04-01 00:00:00');

        $renewal = Invoice::where('type', 'cycle')->orderByDesc('id')->first();
        $this->assertSame(3000, $renewal->subtotal_cents);
        $this->assertSame(1500, $renewal->credit_applied_cents);
        $this->assertSame(1500, $renewal->total_cents);
        $this->assertSame(0, $subscription->fresh()->credit_cents);
    }

    public function test_changing_to_a_different_interval_starts_a_new_period_and_credits_the_unused_time(): void
    {
        $this->freeze('2026-03-01 00:00:00');
        $monthly = $this->plan('Basic', 3000);
        $yearly = $this->plan('Basic', 30000, 'year');
        $subscription = $this->subscribe(null, $monthly);

        $this->freeze('2026-03-16 12:00:00');
        $invoice = app(ChangePlan::class)->handle($subscription, $yearly);

        $this->assertSame(InvoiceType::PlanChange, $invoice->type);
        $this->assertSame([-1500, 30000], $invoice->lines->pluck('amount_cents')->all());
        $this->assertSame(28500, $invoice->total_cents);

        $subscription->refresh();
        $this->assertSame('2026-03-16 12:00:00', $subscription->current_period_start->toDateTimeString());
        $this->assertSame('2027-03-16 12:00:00', $subscription->current_period_end->toDateTimeString());
    }

    public function test_a_declined_upgrade_changes_nothing(): void
    {
        $this->freeze('2026-03-01 00:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        $pro = $this->plan('Pro', 6000);
        $subscription->update(['payment_token' => 'tok_declined']);

        $this->freeze('2026-03-16 12:00:00');
        try {
            app(ChangePlan::class)->handle($subscription, $pro);
            $this->fail('Expected the declined payment to stop the change.');
        } catch (BillingException $e) {
            $this->assertStringContainsString('declined', $e->getMessage());
        }

        $this->assertNotSame($pro->id, $subscription->fresh()->plan_id);
        $this->assertSame(1, Invoice::count());
        $this->assertDatabaseCount('payment_attempts', 1);
    }

    public function test_switching_plan_during_a_trial_is_free_and_billed_at_the_new_price_later(): void
    {
        $this->freeze('2026-03-01 00:00:00');
        $starter = $this->plan('Starter', 1000, 'month', 14);
        $pro = $this->plan('Pro', 6000, 'month', 14);
        $subscription = $this->subscribe(null, $starter);

        $this->freeze('2026-03-05 00:00:00');
        $this->assertNull(app(ChangePlan::class)->handle($subscription, $pro));
        $this->assertSame(0, Invoice::count());

        $this->at('2026-03-15 00:00:00');
        $this->assertSame(6000, Invoice::sole()->total_cents);
    }

    public function test_changing_to_the_same_plan_or_while_past_due_is_refused(): void
    {
        $this->freeze('2026-03-01 00:00:00');
        $basic = $this->plan('Basic', 3000);
        $pro = $this->plan('Pro', 6000);
        $subscription = $this->subscribe(null, $basic);

        try {
            app(ChangePlan::class)->handle($subscription, $basic);
            $this->fail('Same plan should be refused.');
        } catch (BillingException $e) {
            $this->assertStringContainsString('already', $e->getMessage());
        }

        $subscription->forceFill(['status' => SubscriptionStatus::PastDue])->save();
        $this->expectException(BillingException::class);
        app(ChangePlan::class)->handle($subscription, $pro);
    }

    public function test_money_rounding_is_half_up_in_integer_cents(): void
    {
        $this->assertSame(333, Money::ratio(1000, 1, 3));
        $this->assertSame(667, Money::ratio(1000, 2, 3));
        $this->assertSame(1, Money::ratio(1, 1, 2));
        $this->assertSame(0, Money::ratio(1000, 0, 31));
        $this->assertSame(1000, Money::ratio(1000, 31, 31));
        $this->assertSame('$1,234.50', Money::format(123450));
        $this->assertSame('-$15.00', Money::format(-1500));
    }
}
