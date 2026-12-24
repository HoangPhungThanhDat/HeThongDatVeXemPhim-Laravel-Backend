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
        // 🔥 Tự động unlock ghế Held quá 4 phút (chạy mỗi phút)
        $schedule->command('seats:auto-unlock')
            ->everyMinute()
            ->withoutOverlapping();

        // (Các lịch khác nếu sau này cần — thêm vào dưới đây)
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