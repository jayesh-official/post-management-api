<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        Commands\ImportExternalPosts::class,
    ];

    protected function schedule(Schedule $schedule)
    {
        // Incremental batch import every 3 minutes
        $schedule->command('posts:import-external --incremental --batch-size=50')
                 ->everyThreeMinutes()
                 ->withoutOverlapping()
                 ->runInBackground()
                 ->appendOutputTo(storage_path('logs/batch-import.log'));

        // Full import once daily at midnight
        $schedule->command('posts:import-external --batch-size=100')
                 ->dailyAt('00:00')
                 ->withoutOverlapping()
                 ->runInBackground()
                 ->appendOutputTo(storage_path('logs/full-import.log'));
    }

    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
