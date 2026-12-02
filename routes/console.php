<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks. On cPanel add ONE cron job (Cron Jobs → every minute):
|   /usr/local/bin/php /home/<cpanel-user>/dataatease-app/artisan schedule:run >> /dev/null 2>&1
| System settings shows whether the scheduler is running.
*/

// Heartbeat so System settings can tell whether the cron job runs.
Schedule::call(fn () => Cache::forever('scheduler:last-run', now()->toIso8601String()))->everyMinute()->name('heartbeat');

// Applicant reminders (each reminder goes out once, on the configured days).
Schedule::command('dae:send-reminders')->hourlyAt(17)->withoutOverlapping();

// Morning summary of due-soon and overdue cases for staff (Atlanta time, weekdays).
Schedule::command('dae:due-digest')->weekdays()->dailyAt(config('notifications.digest_time'))->timezone('America/New_York')->withoutOverlapping();

// One reminder for each invoice that becomes overdue (weekdays, Atlanta time).
Schedule::command('dae:invoice-reminders')->weekdays()->dailyAt('09:10')->timezone('America/New_York')->withoutOverlapping();
