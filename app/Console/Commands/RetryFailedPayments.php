<?php

namespace App\Console\Commands;

use App\Services\Billing\DunningService;
use Illuminate\Console\Command;

class RetryFailedPayments extends Command
{
    protected $signature = 'billing:retry-payments';

    protected $description = 'Run the dunning ladder: retry due failed payments and expire subscriptions whose last retry failed';

    public function handle(DunningService $dunning): int
    {
        $r = $dunning->runDue();

        $this->info("Retried {$r['retried']}, recovered {$r['recovered']}, expired {$r['expired']}.");

        return self::SUCCESS;
    }
}
