<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Settle OKPAY orders whose callback never arrived.
Schedule::command('okpay:sync')->everyFiveMinutes()->withoutOverlapping();
