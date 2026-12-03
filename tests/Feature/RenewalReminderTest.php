<?php

namespace Tests\Feature;

use App\Actions\Billing\CancelSubscription;
use App\Mail\RenewalReminderMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class RenewalReminderTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public function test_the_reminder_goes_out_once_inside_the_window(): void
    {
        Mail::fake();
        $this->freeze('2026-03-01 12:00:00');
        $user = $this->customer();
        $this->subscribe($user, $this->plan('Basic', 3000));

        $this->at('2026-03-28 12:00:00');
        Mail::assertNothingSent();

        $this->at('2026-03-29 12:00:00');
        Mail::assertSent(RenewalReminderMail::class, fn ($mail) => $mail->hasTo($user->email));

        $this->at('2026-03-29 18:00:00');
        $this->at('2026-03-30 12:00:00');
        $this->artisan('billing:send-reminders')->assertSuccessful();
        Mail::assertSent(RenewalReminderMail::class, 1);
    }

    public function test_the_next_period_gets_its_own_reminder(): void
    {
        Mail::fake();
        $this->freeze('2026-03-01 12:00:00');
        $this->subscribe(null, $this->plan('Basic', 3000));

        $this->at('2026-03-29 12:00:00');
        $this->at('2026-04-01 12:00:00');
        $this->at('2026-04-28 12:00:00');

        Mail::assertSent(RenewalReminderMail::class, 2);
    }

    public function test_a_subscription_that_will_cancel_gets_no_renewal_reminder(): void
    {
        Mail::fake();
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        app(CancelSubscription::class)->handle($subscription, CancelSubscription::AT_PERIOD_END);

        $this->at('2026-03-30 12:00:00');

        Mail::assertNothingSent();
    }

    public function test_trials_are_reminded_before_they_convert(): void
    {
        Mail::fake();
        $this->freeze('2026-03-01 12:00:00');
        $this->subscribe(null, $this->plan('Pro', 5000, 'month', 14));

        $this->at('2026-03-10 12:00:00');
        Mail::assertNothingSent();

        $this->at('2026-03-12 12:00:00');
        Mail::assertSent(RenewalReminderMail::class, fn ($mail) => str_contains($mail->envelope()->subject, 'trial'));
    }

    public function test_the_email_states_the_amount_and_date(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));

        $html = (new RenewalReminderMail($subscription->load('user', 'plan')))->render();

        $this->assertStringContainsString('$30.00', $html);
        $this->assertStringContainsString('April 1, 2026', $html);
    }
}
