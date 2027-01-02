<?php

use App\Services\NotificationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('marketplace:release-earnings')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::call(function () {
    $disk = Storage::disk('local');
    $expires = now()->subHours(2)->timestamp;
    foreach ($disk->allFiles('design-staging') as $path) {
        if ($disk->lastModified($path) < $expires) {
            $disk->delete($path);
        }
    }
})->name('clear-expired-design-uploads')->hourly()->withoutOverlapping();

Schedule::call(fn () => app(NotificationService::class)->publishScheduledDesignAlerts())
    ->name('design-publication-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping();
