<?php

namespace App\Console\Commands;

use App\Services\Billing\RenewalReminderService;
use Illuminate\Console\Command;

class SendRenewalReminders extends Command
{
    protected $signature = 'billing:send-reminders';

    protected $description = 'Email customers a few days before their subscription renews or their trial ends';

    public function handle(RenewalReminderService $reminders): int
    {
        $this->info('Sent '.$reminders->sendDue().' reminder(s).');

        return self::SUCCESS;
    }
}
