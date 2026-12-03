<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class BillingPagesTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/billing')->assertRedirect('/login');
        $this->get('/admin/subscriptions')->assertRedirect('/login');
    }

    public function test_login_logout_and_bad_credentials(): void
    {
        $user = User::factory()->create(['email' => 'a@b.test']);

        $this->post('/login', ['email' => 'a@b.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'a@b.test', 'password' => 'password'])->assertRedirect('/billing');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_customer_billing_page_lists_their_invoices_and_state(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $user = $this->customer();
        $this->subscribe($user, $this->plan('Basic', 3000));
        $this->subscribe(null, $this->plan('Other', 7777));

        $this->actingAs($user)->get('/billing')
            ->assertOk()
            ->assertSee('Basic')
            ->assertSee('INV-000001')
            ->assertSee('$30.00')
            ->assertSee('Paid')
            ->assertSee('Renews on')
            ->assertDontSee('INV-000002')
            ->assertSee('Abdallah Elhasany | عبدالله الحسني', false)
            ->assertSee('css/app.css', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
    }

    public function test_a_past_due_customer_sees_the_warning_and_can_retry(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $user = $this->customer();
        $subscription = $this->subscribe($user, $this->plan('Basic', 3000), 'tok_declined');

        $this->actingAs($user)->get('/billing')->assertSee('Your last payment failed')->assertSee('Retry payment now');

        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/retry")->assertSessionHasErrors('payment');

        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/payment-method", ['payment_token' => 'tok_visa'])->assertRedirect('/billing');
        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/retry")->assertRedirect('/billing')->assertSessionHas('status');

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_subscribing_through_the_form(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $user = $this->customer();
        $plan = $this->plan('Pro', 5000, 'month', 14);

        $this->actingAs($user)->post('/subscriptions', ['plan_id' => $plan->id, 'payment_token' => 'tok_visa'])
            ->assertRedirect('/billing');

        $this->assertSame(SubscriptionStatus::Trialing, $user->currentSubscription()->status);
        $this->assertSame(0, Invoice::count());

        $this->actingAs($user)->post('/subscriptions', ['plan_id' => $plan->id, 'payment_token' => 'tok_visa'])
            ->assertSessionHasErrors('plan_id');
    }

    public function test_subscribe_validation(): void
    {
        $user = $this->customer();
        $inactive = $this->plan('Old', 100);
        $inactive->update(['is_active' => false]);

        $this->actingAs($user)->post('/subscriptions', ['plan_id' => 9999, 'payment_token' => 'tok_visa'])->assertSessionHasErrors('plan_id');
        $this->actingAs($user)->post('/subscriptions', ['plan_id' => $inactive->id, 'payment_token' => 'tok_visa'])->assertSessionHasErrors('plan_id');
        $this->actingAs($user)->post('/subscriptions', ['plan_id' => $this->plan()->id, 'payment_token' => 'real-card-number'])->assertSessionHasErrors('payment_token');
        $this->assertSame(0, $user->subscriptions()->count());
    }

    public function test_changing_plan_and_canceling_through_the_form(): void
    {
        $this->freeze('2026-03-01 00:00:00');
        $user = $this->customer();
        $subscription = $this->subscribe($user, $this->plan('Basic', 3000));
        $pro = $this->plan('Pro', 6000);

        $this->freeze('2026-03-16 12:00:00');
        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/plan", ['plan_id' => $pro->id])->assertRedirect('/billing');
        $this->assertSame($pro->id, $subscription->fresh()->plan_id);
        $this->assertSame(2, Invoice::count());

        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/cancel", ['mode' => 'bogus'])->assertSessionHasErrors('mode');

        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/cancel", ['mode' => 'period_end'])->assertRedirect('/billing');
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->actingAs($user)->get('/billing')->assertSee('Cancellation is scheduled')->assertSee('Keep my subscription');

        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/resume")->assertRedirect('/billing');
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);

        $this->actingAs($user)->post("/subscriptions/{$subscription->id}/cancel", ['mode' => 'now'])->assertRedirect('/billing');
        $this->assertSame(SubscriptionStatus::Canceled, $subscription->fresh()->status);
    }

    public function test_customers_cannot_see_or_touch_other_customers_billing(): void
    {
        $owner = $this->customer();
        $stranger = $this->customer();
        $subscription = $this->subscribe($owner, $this->plan('Basic', 3000));
        $invoice = Invoice::sole();

        $this->actingAs($stranger)->get("/invoices/{$invoice->number}")->assertForbidden();
        $this->actingAs($stranger)->get("/subscriptions/{$subscription->id}")->assertForbidden();
        $this->actingAs($stranger)->post("/subscriptions/{$subscription->id}/cancel", ['mode' => 'now'])->assertForbidden();
        $this->actingAs($stranger)->post("/subscriptions/{$subscription->id}/plan", ['plan_id' => $this->plan('X', 1)->id])->assertForbidden();
        $this->actingAs($stranger)->post("/subscriptions/{$subscription->id}/payment-method", ['payment_token' => 'tok_declined'])->assertForbidden();
        $this->actingAs($stranger)->post("/subscriptions/{$subscription->id}/retry")->assertForbidden();

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
        $this->assertSame('tok_visa', $subscription->fresh()->payment_token);

        $this->actingAs($owner)->get("/invoices/{$invoice->number}")->assertOk()->assertSee('INV-000001')->assertSee('Payment attempts');
    }

    public function test_admins_can_read_but_not_manage_customer_subscriptions(): void
    {
        $admin = User::factory()->admin()->create();
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        $this->actingAs($admin)->get("/subscriptions/{$subscription->id}")->assertOk()->assertSee('History');
        $this->actingAs($admin)->get('/invoices/'.Invoice::sole()->number)->assertOk();
        $this->actingAs($admin)->post("/subscriptions/{$subscription->id}/cancel", ['mode' => 'now'])->assertForbidden();
    }

    public function test_the_admin_overview_shows_mrr_and_filters_by_status(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $admin = User::factory()->admin()->create();
        $plan = $this->plan('Basic', 3000);
        $good = $this->customer();
        $bad = $this->customer();
        $this->subscribe($good, $plan);
        $this->subscribe($bad, $plan, 'tok_declined');

        $this->actingAs($admin)->get('/admin/subscriptions')
            ->assertOk()->assertSee('$60.00')->assertSee($good->email)->assertSee($bad->email)->assertSee('At risk');

        $this->actingAs($admin)->get('/admin/subscriptions?status=past_due')
            ->assertOk()->assertSee($bad->email)->assertDontSee($good->email);

        $this->actingAs($this->customer())->get('/admin/subscriptions')->assertForbidden();
    }

    public function test_error_pages_are_themed(): void
    {
        $this->get('/nope')->assertNotFound()->assertSee('Page not found')->assertSee('Abdallah Elhasany | عبدالله الحسني', false);

        $other = $this->subscribe(null, $this->plan());
        $this->actingAs($this->customer())->get("/subscriptions/{$other->id}")
            ->assertForbidden()->assertSee('You do not have access')->assertSee('Abdallah Elhasany', false);

        foreach ([419, 429, 500, 503] as $code) {
            $this->assertStringContainsString((string) $code, view("errors.$code")->render());
        }
    }

    public function test_the_scheduler_runs_the_three_billing_commands(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('billing:generate-invoices')
            ->expectsOutputToContain('billing:retry-payments')
            ->expectsOutputToContain('billing:send-reminders')
            ->assertSuccessful();
    }
}
