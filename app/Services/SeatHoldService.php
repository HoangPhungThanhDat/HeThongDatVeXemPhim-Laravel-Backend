<?php

namespace App\Services;

use App\Models\Showtimeseat;
use Illuminate\Support\Facades\Redis;

class SeatHoldService
{
    /** Thời gian giữ ghế (giây) — 4 phút */
    const HOLD_TTL_SECONDS = 240;

    private static function key(int $showtimeSeatId): string
    {
        return "seat:hold:{$showtimeSeatId}";
    }

    /**
     * Lưu thông tin giữ ghế vào Redis
     *
     * @return array{userId:int, heldAt:int, expiredAt:int}
     */
    public static function hold(int $showtimeSeatId, int $userId): array
    {
        $now       = time();
        $expiredAt = $now + self::HOLD_TTL_SECONDS;

        $data = [
            'userId'    => $userId,
            'heldAt'    => $now,
            'expiredAt' => $expiredAt,
        ];

        Redis::setex(self::key($showtimeSeatId), self::HOLD_TTL_SECONDS, json_encode($data));

        return $data;
    }

    /**
     * Lấy thông tin giữ ghế (null nếu không tồn tại / hết hạn)
     */
    public static function get(int $showtimeSeatId): ?array
    {
        $raw = Redis::get(self::key($showtimeSeatId));
        if (!$raw) return null;

        $data = json_decode($raw, true);
        if (!is_array($data)) return null;

        if (($data['expiredAt'] ?? 0) <= time()) {
            self::release($showtimeSeatId);
            return null;
        }

        return $data;
    }

    /**
     * Giải phóng ghế (khi user bỏ chọn / thanh toán xong)
     */
    public static function release(int $showtimeSeatId): void
    {
        Redis::del(self::key($showtimeSeatId));
    }

    /**
     * Lấy tất cả ghế đang Held của 1 showtime (dùng khi F5)
     */
    public static function getHeldSeatsForShowtime(int $showtimeId): array
    {
        $seatIds = Showtimeseat::where('ShowtimeId', $showtimeId)
            ->where('Status', 'Held')
            ->pluck('ShowtimeSeatId');

        $result = [];
        foreach ($seatIds as $seatId) {
            $hold = self::get((int) $seatId);
            if ($hold) {
                $result[] = [
                    'ShowtimeSeatId' => (int) $seatId,
                    'userId'         => (int) $hold['userId'],
                    'expiredAt'      => (int) $hold['expiredAt'],
                    'heldAt'         => (int) $hold['heldAt'],
                ];
            }
        }

        return $result;
    }

    /**
     * Tìm các ghế Held đã hết hạn (dùng cho cron auto-unlock)
     *
     * @return \Illuminate\Support\Collection
     */
    public static function findExpiredHeldSeats()
    {
        $heldSeats = Showtimeseat::where('Status', 'Held')->get();

        return $heldSeats->filter(function ($seat) {
            return self::get((int) $seat->ShowtimeSeatId) === null;
        })->values();
    }
}