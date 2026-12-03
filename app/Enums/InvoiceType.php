<?php

namespace App\Enums;

enum InvoiceType: string
{
    case Cycle = 'cycle';
    case Proration = 'proration';
    case PlanChange = 'plan_change';

    public function label(): string
    {
        return match ($this) {
            self::Cycle => 'Billing cycle',
            self::Proration => 'Mid-cycle change',
            self::PlanChange => 'Plan change',
        };
    }
}
