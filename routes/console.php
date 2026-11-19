<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every minute is cheap: the command only queries schedules whose next run is due.
Schedule::command('backups:run')->everyMinute()->withoutOverlapping();

Schedule::command('backups:prune')->dailyAt('03:30')->withoutOverlapping();
