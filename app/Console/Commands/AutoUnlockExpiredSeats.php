<?php

namespace App\Console\Commands;

use App\Services\SeatHoldService;
use App\Services\SocketService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoUnlockExpiredSeats extends Command
{
    protected $signature   = 'seats:auto-unlock';
    protected $description = 'Tự động unlock ghế Held đã hết hạn giữ (4 phút)';

    public function handle(): int
    {
        $expired = SeatHoldService::findExpiredHeldSeats();

        if ($expired->isEmpty()) {
            $this->info('Không có ghế nào hết hạn.');
            return self::SUCCESS;
        }

        foreach ($expired as $seat) {
            $seat->update(['Status' => 'Available', 'UpdatedAt' => now()]);

            try {
                SocketService::seatUnlocked((int) $seat->ShowtimeId, (int) $seat->ShowtimeSeatId);
            } catch (\Throwable $e) {
                Log::error('Auto unlock broadcast failed: ' . $e->getMessage());
            }
        }

        $this->info("Đã giải phóng {$expired->count()} ghế hết hạn.");
        return self::SUCCESS;
    }
}