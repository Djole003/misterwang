<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler
|--------------------------------------------------------------------------
| Laravel 11/12 – scheduler se definiše OVDE
*/

Schedule::command('orders:finish')->everyMinute();

// Prebačeno iz app/Console/Kernel.php, koji Laravel 12 ne učitava (zato se ranije nije izvršavalo)
Schedule::command('orders:close-old')
    ->everyFiveMinutes()
    ->withoutOverlapping();
