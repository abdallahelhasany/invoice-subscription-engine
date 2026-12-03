<?php

namespace App\Models;

use App\Enums\BillingInterval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = ['name', 'slug', 'interval', 'price_cents', 'trial_days', 'is_active'];

    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'price_cents' => 'integer',
            'trial_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** Price normalised to one month, in fractional cents, for MRR. */
    public function monthlyEquivalentCents(): float
    {
        return $this->price_cents / $this->interval->months();
    }
}
