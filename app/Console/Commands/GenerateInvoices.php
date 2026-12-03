<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingCycleService;
use Illuminate\Console\Command;

class GenerateInvoices extends Command
{
    protected $signature = 'billing:generate-invoices';

    protected $description = 'Invoice every subscription whose period has ended (trial end, renewal) and honour period-end cancellations';

    public function handle(BillingCycleService $cycle): int
    {
        $result = $cycle->renewDue();

        $this->info("Renewed {$result['processed']} subscription(s), {$result['failed']} errored.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
