<?php

namespace App\Console\Commands;

use App\Services\SeatHoldService;
use Illuminate\Console\Command;

class AutoUnlockExpiredSeats extends Command
{
    protected $signature   = 'seats:auto-unlock';
    protected $description = 'Tự động unlock ghế Held đã hết hạn giữ (4 phút)';

    public function handle(): int
    {
        // findExpiredHeldSeats() đã tự gọi releaseAndUpdateDb()
        // cho từng ghế hết hạn bên trong self::get()
        $expired = SeatHoldService::findExpiredHeldSeats();

        if ($expired->isEmpty()) {
            $this->info('Không có ghế nào hết hạn.');
            return self::SUCCESS;
        }

        $this->info("Đã giải phóng {$expired->count()} ghế hết hạn.");
        return self::SUCCESS;
    }
}