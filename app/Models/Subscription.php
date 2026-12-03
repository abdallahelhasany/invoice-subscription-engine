<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $fillable = [
        'user_id', 'plan_id', 'status', 'payment_token', 'trial_ends_at', 'billing_anchor_at',
        'current_period_start', 'current_period_end', 'cancel_at_period_end', 'canceled_at', 'ended_at',
        'credit_cents', 'dunning_started_at', 'dunning_attempts', 'next_retry_at', 'renewal_reminded_for',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'trial_ends_at' => 'datetime',
            'billing_anchor_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'canceled_at' => 'datetime',
            'ended_at' => 'datetime',
            'credit_cents' => 'integer',
            'dunning_started_at' => 'datetime',
            'dunning_attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'renewal_reminded_for' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class);
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    public function isChargeable(): bool
    {
        return in_array($this->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active], true);
    }

    public function paymentLabel(): string
    {
        return config('billing.simulated_cards.'.$this->payment_token, 'Unknown payment method');
    }
}
