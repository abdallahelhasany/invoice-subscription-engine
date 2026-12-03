<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Support\Money;

/**
 * Monthly recurring revenue. Yearly plans count at price / 12. Trialing subscriptions have not
 * paid yet and are excluded. Past due subscriptions are still counted but also reported as at risk.
 * Subscriptions scheduled to cancel at period end still count until they end.
 */
class MrrCalculator
{
    /**
     * @return array{mrr_cents: int, arr_cents: int, at_risk_cents: int, paying: int, by_plan: list<array{plan: string, interval: string, subscribers: int, mrr_cents: int}>}
     */
    public function calculate(): array
    {
        $subscriptions = Subscription::query()
            ->with('plan')
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])
            ->get();

        $byPlan = [];
        $atRisk = 0;

        foreach ($subscriptions->groupBy('plan_id') as $group) {
            $plan = $group->first()->plan;
            $monthly = Money::ratio($plan->price_cents * $group->count(), 1, $plan->interval->months());
            $byPlan[] = [
                'plan' => $plan->name,
                'interval' => $plan->interval->value,
                'subscribers' => $group->count(),
                'mrr_cents' => $monthly,
            ];

            $pastDue = $group->where('status', SubscriptionStatus::PastDue)->count();
            $atRisk += Money::ratio($plan->price_cents * $pastDue, 1, $plan->interval->months());
        }

        usort($byPlan, fn ($a, $b) => $b['mrr_cents'] <=> $a['mrr_cents']);
        $mrr = array_sum(array_column($byPlan, 'mrr_cents'));

        return [
            'mrr_cents' => $mrr,
            'arr_cents' => $mrr * 12,
            'at_risk_cents' => $atRisk,
            'paying' => $subscriptions->count(),
            'by_plan' => $byPlan,
        ];
    }
}
