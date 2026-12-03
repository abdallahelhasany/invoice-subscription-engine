<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['Starter', 'starter-monthly', 'month', 1200, 14],
            ['Growth', 'growth-monthly', 'month', 3900, 14],
            ['Scale', 'scale-monthly', 'month', 9900, 14],
            ['Starter', 'starter-yearly', 'year', 12000, 0],
            ['Growth', 'growth-yearly', 'year', 39000, 0],
            ['Scale', 'scale-yearly', 'year', 99000, 0],
        ];

        foreach ($plans as [$name, $slug, $interval, $price, $trial]) {
            Plan::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'interval' => $interval,
                'price_cents' => $price,
                'trial_days' => $trial,
                'is_active' => true,
            ]);
        }
    }
}
