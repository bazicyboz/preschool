<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduler: run `php artisan schedule:run` every minute (cron or the
| scheduler container in production).
*/

Schedule::command('crm:send-follow-up-reminders')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('finance:mark-overdue')->dailyAt('00:05')->timezone('Asia/Dubai')->onOneServer();
Schedule::command('communication:publish-announcements')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('daycare:bill-month')->monthlyOn(1, '06:00')->timezone('Asia/Dubai')->onOneServer();
Schedule::command('reports:prune-exports')->dailyAt('03:00')->timezone('Asia/Dubai')->onOneServer();

if (config('preschool.queue_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping()->onOneServer();
}
