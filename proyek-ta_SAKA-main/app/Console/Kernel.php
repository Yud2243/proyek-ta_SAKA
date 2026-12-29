<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('saka:publish-scheduled-articles')->everyMinute()->withoutOverlapping(10);
        $schedule->command('saka:verify-publications')->everyMinute()->withoutOverlapping(10);
        $schedule->command('saka:sync-articles')->everyMinute()->withoutOverlapping(10);
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
