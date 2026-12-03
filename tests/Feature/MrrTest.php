<?php

namespace Tests\Feature;

use App\Actions\Billing\CancelSubscription;
use App\Services\Billing\MrrCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class MrrTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public function test_mrr_normalises_yearly_counts_past_due_and_ignores_trials_and_canceled(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $monthly = $this->plan('Basic', 3000);
        $yearly = $this->plan('Basic', 12000, 'year');
        $trialPlan = $this->plan('Pro', 9900, 'month', 10);

        $this->subscribe(null, $monthly);
        $this->subscribe(null, $monthly);
        $this->subscribe(null, $yearly);
        $this->subscribe(null, $trialPlan);                      // trialing: not paid yet
        $this->subscribe(null, $monthly, 'tok_declined');        // past due: counted, at risk
        app(CancelSubscription::class)->handle($this->subscribe(null, $monthly), CancelSubscription::NOW);

        $mrr = app(MrrCalculator::class)->calculate();

        $this->assertSame(3000 + 3000 + 1000 + 3000, $mrr['mrr_cents']);
        $this->assertSame($mrr['mrr_cents'] * 12, $mrr['arr_cents']);
        $this->assertSame(3000, $mrr['at_risk_cents']);
        $this->assertSame(4, $mrr['paying']);
        $this->assertSame('Basic', $mrr['by_plan'][0]['plan']);
    }

    public function test_yearly_revenue_is_rounded_to_the_nearest_cent_per_plan(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $yearly = $this->plan('Odd', 10000, 'year');
        $this->subscribe(null, $yearly);

        $this->assertSame(833, app(MrrCalculator::class)->calculate()['mrr_cents']);
    }

    public function test_a_subscription_set_to_cancel_still_counts_until_it_ends(): void
    {
        $this->freeze('2026-03-01 12:00:00');
        $subscription = $this->subscribe(null, $this->plan('Basic', 3000));
        app(CancelSubscription::class)->handle($subscription, CancelSubscription::AT_PERIOD_END);

        $this->assertSame(3000, app(MrrCalculator::class)->calculate()['mrr_cents']);

        $this->at('2026-04-01 12:00:00');
        $this->assertSame(0, app(MrrCalculator::class)->calculate()['mrr_cents']);
    }

    public function test_no_subscriptions_means_zero(): void
    {
        $this->assertSame(0, app(MrrCalculator::class)->calculate()['mrr_cents']);
    }
}
