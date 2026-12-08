<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\GenerateUserCustomIds::class,
        \App\Console\Commands\GenerateProjectCustomIds::class,
        // Add other commands here if you have them
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Queue liveness for GET /api/health (requires `* * * * * php artisan schedule:run`)
        $schedule->job(new \App\Jobs\QueueHeartbeatJob())->everyMinute();

        // Purge Sanctum tokens that expired more than 24h ago (7-day bearer lifetime)
        $schedule->command('sanctum:prune-expired --hours=24')->daily();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}