<?php

use App\BookingWorkflow;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('resort:refresh-availability', function (BookingWorkflow $workflow): void {
    App\Models\Resource::where('is_active', true)->whereIn('status', ['available', 'booked'])
        ->chunkById(100, function ($resources) use ($workflow): void {
            foreach ($resources as $resource) {
                DB::transaction(function () use ($workflow, $resource): void {
                    $workflow->syncAvailability($workflow->lockResource($resource->id));
                }, 3);
            }
        });
    $this->info('Room availability refreshed.');
})->purpose('Refresh occupancy after check-in and check-out dates change');

Schedule::command('resort:refresh-availability')->everyMinute()->withoutOverlapping();
Schedule::call(function (): void {
    Cache::put('operations:scheduler_heartbeat', now()->timestamp, now()->addMinutes(10));
})->name('resort-scheduler-heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('resort:backup')->dailyAt('03:00')->withoutOverlapping(120);
