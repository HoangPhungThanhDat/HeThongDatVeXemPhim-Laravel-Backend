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

// 🧹 Dọn log cũ hơn 30 ngày vào 1:00 sáng mỗi ngày
Schedule::command('auditlogs:clean')->dailyAt('01:00');

// 🔥 Tự động unlock ghế Held quá 4 phút (chạy mỗi phút)
Schedule::command('seats:auto-unlock')
    ->everyMinute()
    ->withoutOverlapping();