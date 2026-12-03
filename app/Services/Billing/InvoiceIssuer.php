<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class InvoiceIssuer
{
    public function __construct(private InvoiceNumberGenerator $numbers) {}

    /**
     * Issue the invoice for one period. Asking again for the same subscription, type and
     * period start returns the invoice that already exists instead of creating a second one.
     *
     * Account credit is applied first. A negative balance of lines (a downgrade) is carried
     * onto the subscription as credit for the next invoice.
     *
     * @param  list<array{0: string, 1: int}>  $lines  description and amount in cents
     */
    public function issue(
        Subscription $subscription,
        InvoiceType $type,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        array $lines,
    ): Invoice {
        $existing = $this->find($subscription, $type, $periodStart);
        if ($existing) {
            return $existing;
        }

        try {
            return DB::transaction(fn () => $this->create($subscription, $type, $periodStart, $periodEnd, $lines));
        } catch (UniqueConstraintViolationException) {
            return $this->find($subscription, $type, $periodStart) ?? throw new \LogicException('Invoice vanished after a duplicate key error.');
        }
    }

    private function find(Subscription $subscription, InvoiceType $type, CarbonInterface $periodStart): ?Invoice
    {
        return Invoice::query()
            ->where('subscription_id', $subscription->id)
            ->where('type', $type->value)
            ->where('period_start', $periodStart)
            ->first();
    }

    private function create(Subscription $subscription, InvoiceType $type, CarbonInterface $start, CarbonInterface $end, array $lines): Invoice
    {
        $subtotal = array_sum(array_column($lines, 1));
        $applied = 0;

        if ($subtotal > 0) {
            $applied = min($subscription->credit_cents, $subtotal);
            if ($applied > 0) {
                $lines[] = ['Account credit applied', -$applied];
                $subscription->credit_cents -= $applied;
            }
        } elseif ($subtotal < 0) {
            $lines[] = ['Credit carried forward to your next invoice', -$subtotal];
            $subscription->credit_cents += -$subtotal;
        }

        $total = max($subtotal - $applied, 0);
        $subscription->save();

        $invoice = Invoice::create([
            'number' => $this->numbers->next(),
            'subscription_id' => $subscription->id,
            'user_id' => $subscription->user_id,
            'type' => $type,
            'status' => $total === 0 ? InvoiceStatus::Paid : InvoiceStatus::Open,
            'period_start' => $start,
            'period_end' => $end,
            'subtotal_cents' => $subtotal,
            'credit_applied_cents' => $applied,
            'total_cents' => $total,
            'currency' => config('billing.currency'),
            'issued_at' => now(),
            'paid_at' => $total === 0 ? now() : null,
        ]);

        foreach (array_values($lines) as $position => [$description, $amount]) {
            $invoice->lines()->create(['description' => $description, 'amount_cents' => $amount, 'position' => $position]);
        }

        return $invoice;
    }
}
