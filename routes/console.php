<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('accounts:delete-expired')->hourly()->timezone('UTC')->withoutOverlapping(60);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('weddings:sync-lifecycle')->dailyAt('00:01')->timezone('Asia/Jakarta');

Schedule::command('guests:purge-verification')->hourly()->timezone('UTC')->withoutOverlapping(60);

Schedule::command('guests:dispatch-removals')->everyMinute()->withoutOverlapping();

Schedule::command('events:sync-lifecycle')->everyMinute()->timezone('Asia/Jakarta')->withoutOverlapping(5);
