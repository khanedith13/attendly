<?php

use App\Jobs\RecordQueueHeartbeat;
use App\Services\Heartbeats;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:mark-absent')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('events:send-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('attendance:purge-selfies')
    ->dailyAt('03:00')
    ->withoutOverlapping();

Schedule::call(fn () => app(Heartbeats::class)->recordScheduler())
    ->name('scheduler-heartbeat')
    ->everyMinute();

Schedule::job(new RecordQueueHeartbeat)
    ->everyMinute();