<?php

namespace Database\Seeders;

use App\Actions\Billing\CancelSubscription;
use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\SubscribeToPlan;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\BillingCycleService;
use App\Services\Billing\DunningService;
use App\Services\Billing\RenewalReminderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Builds a believable history by replaying the real services day by day, with a moving clock.
 * Nothing is inserted by hand: every invoice, retry and state change comes from the engine.
 */
class DemoSeeder extends Seeder
{
    public function run(SubscribeToPlan $subscribe, ChangePlan $change, CancelSubscription $cancel, BillingCycleService $cycle, DunningService $dunning, RenewalReminderService $reminders): void
    {
        config(['mail.default' => 'array']);

        $password = Hash::make('password');
        $user = fn (string $name, string $email, string $role = 'customer') => tap(User::create([
            'name' => $name, 'email' => $email, 'password' => $password,
        ]), fn (User $u) => $u->forceFill(['role' => $role])->save());

        $user('Admin', 'admin@billing.test', 'admin');
        $alice = $user('Alice Mansour', 'alice@billing.test');
        $bruno = $user('Bruno Costa', 'bruno@billing.test');
        $carla = $user('Carla Nguyen', 'carla@billing.test');
        $dev = $user('Dev Patel', 'dev@billing.test');
        $eman = $user('Eman Saleh', 'eman@billing.test');
        $farid = $user('Farid Haddad', 'farid@billing.test');

        $plan = fn (string $slug) => Plan::where('slug', $slug)->firstOrFail();

        // day offset (negative = days ago) => what happens that day
        $script = [
            -200 => fn () => $subscribe->handle($bruno, $plan('starter-yearly'), 'tok_visa'),
            -70 => fn () => $subscribe->handle($alice, $plan('growth-monthly'), 'tok_visa'),
            -50 => fn () => $subscribe->handle($dev, $plan('scale-monthly'), 'tok_visa'),
            -40 => fn () => $subscribe->handle($eman, $plan('starter-monthly'), 'tok_visa'),
            -30 => fn () => $subscribe->handle($farid, $plan('starter-yearly'), 'tok_declined'),
            -20 => fn () => $change->handle($alice->currentSubscription(), $plan('scale-monthly')),
            -10 => function () use ($alice, $dev, $change, $plan) {
                $change->handle($alice->currentSubscription(), $plan('growth-monthly'));
                $dev->currentSubscription()->update(['payment_token' => 'tok_insufficient_funds']);
            },
            -5 => fn () => $subscribe->handle($carla, $plan('growth-monthly'), 'tok_visa'),
            -3 => fn () => $cancel->handle($eman->currentSubscription(), CancelSubscription::AT_PERIOD_END),
        ];

        $base = Carbon::now();
        for ($day = -200; $day <= 0; $day++) {
            Carbon::setTestNow($base->copy()->addDays($day));

            if (isset($script[$day])) {
                $script[$day]();
            }

            $cycle->renewDue();
            $dunning->runDue();
            $reminders->sendDue();
        }

        Carbon::setTestNow();
    }
}
