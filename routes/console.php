<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('billing:generate-invoices')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('billing:retry-payments')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('billing:send-reminders')->dailyAt('09:00')->withoutOverlapping()->onOneServer();
