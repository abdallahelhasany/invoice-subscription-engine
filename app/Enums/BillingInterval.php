<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

enum BillingInterval: string
{
    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return $this === self::Month ? 'Monthly' : 'Yearly';
    }

    public function months(): int
    {
        return $this === self::Month ? 1 : 12;
    }

    /**
     * End of the period that starts at $from. The anchor keeps the billing day stable:
     * a subscription anchored on the 31st bills on Feb 28, then goes back to the 31st in March.
     */
    public function periodEnd(CarbonInterface $from, CarbonInterface $anchor): CarbonImmutable
    {
        $candidate = CarbonImmutable::instance($from)->addMonthsNoOverflow($this->months());

        return $candidate->setDay(min($anchor->day, $candidate->daysInMonth));
    }
}
