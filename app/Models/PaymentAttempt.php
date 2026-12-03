<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'attempt_number', 'status', 'amount_cents', 'failure_reason', 'attempted_at'];

    protected function casts(): array
    {
        return ['attempted_at' => 'datetime', 'amount_cents' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function succeeded(): bool
    {
        return $this->status === 'succeeded';
    }
}
