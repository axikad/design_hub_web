<?php

use App\Services\NotificationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('marketplace:release-earnings')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::call(fn () => app(NotificationService::class)->publishScheduledDesignAlerts())
    ->name('design-publication-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping();
