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
        // $schedule->command('inspire')->hourly();
        
        // Daily billing job
        $schedule->command('billing:daily')->daily();
        
        // Session cleanup job
        $schedule->command('sessions:cleanup')->hourly();
        
        // Payment reconciliation job
        $schedule->command('payments:reconcile')->hourly();
        
        // System health check
        $schedule->command('system:health-check')->everyFiveMinutes();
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
