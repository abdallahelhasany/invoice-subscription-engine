<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Time-based proration, to the second, in integer cents (half up).
 *
 * credit  = old price * unused time / period length
 * charge  = new price * unused time / period length   (same interval: the rest of this period)
 */
class ProrationCalculator
{
    /** @return array{credit: int, charge: int, net: int, remaining: int, total: int} */
    public function sameInterval(Subscription $subscription, Plan $newPlan, CarbonInterface $at): array
    {
        [$remaining, $total] = $this->window($subscription, $at);
        $credit = Money::ratio($subscription->plan->price_cents, $remaining, $total);
        $charge = Money::ratio($newPlan->price_cents, $remaining, $total);

        return ['credit' => $credit, 'charge' => $charge, 'net' => $charge - $credit, 'remaining' => $remaining, 'total' => $total];
    }

    /** Unused value of the current plan, used when the interval changes and a fresh period starts. */
    public function unusedCredit(Subscription $subscription, CarbonInterface $at): int
    {
        [$remaining, $total] = $this->window($subscription, $at);

        return Money::ratio($subscription->plan->price_cents, $remaining, $total);
    }

    /** @return array{0: int, 1: int} seconds left in the period and total seconds of the period */
    private function window(Subscription $subscription, CarbonInterface $at): array
    {
        $start = $subscription->current_period_start->getTimestamp();
        $end = $subscription->current_period_end->getTimestamp();
        $total = max($end - $start, 1);
        $remaining = min(max($end - $at->getTimestamp(), 0), $total);

        return [$remaining, $total];
    }
}
