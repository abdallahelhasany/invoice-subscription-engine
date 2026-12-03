<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Gapless sequential numbers. The counter row is locked by the increment, so two
 * concurrent issuers cannot receive the same number, and a rolled back invoice gives its number back.
 */
class InvoiceNumberGenerator
{
    public function next(): string
    {
        return DB::transaction(function () {
            DB::table('invoice_sequences')->insertOrIgnore(['name' => 'invoice', 'value' => 0]);
            DB::table('invoice_sequences')->where('name', 'invoice')->increment('value');
            $value = (int) DB::table('invoice_sequences')->where('name', 'invoice')->value('value');

            return config('billing.invoice_prefix').str_pad((string) $value, 6, '0', STR_PAD_LEFT);
        });
    }
}
