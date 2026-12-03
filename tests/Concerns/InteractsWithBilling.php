<?php

namespace Tests\Concerns;

use App\Actions\Billing\SubscribeToPlan;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingCycleService;
use App\Services\Billing\DunningService;
use App\Services\Billing\RenewalReminderService;
use Illuminate\Support\Carbon;

trait InteractsWithBilling
{
    protected function freeze(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'UTC'));
    }

    protected function plan(string $name = 'Basic', int $price = 3000, string $interval = 'month', int $trialDays = 0): Plan
    {
        return Plan::create([
            'name' => $name,
            'slug' => strtolower($name).'-'.$interval.'-'.uniqid(),
            'interval' => $interval,
            'price_cents' => $price,
            'trial_days' => $trialDays,
            'is_active' => true,
        ]);
    }

    protected function customer(): User
    {
        return User::factory()->create();
    }

    protected function subscribe(?User $user, Plan $plan, string $token = 'tok_visa'): Subscription
    {
        return app(SubscribeToPlan::class)->handle($user ?? $this->customer(), $plan, $token);
    }

    /** What the scheduler does: invoice, dunning, reminders. */
    protected function runBilling(): void
    {
        app(BillingCycleService::class)->renewDue();
        app(DunningService::class)->runDue();
        app(RenewalReminderService::class)->sendDue();
    }

    protected function at(string $moment): void
    {
        $this->freeze($moment);
        $this->runBilling();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
