<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class SocketService
{
    const CHANNEL = 'booking-events';

    public static function emit(string $room, string $event, array $data = []): void
    {
        try {
            Redis::connection()->publish(self::CHANNEL, json_encode([
                'room'  => $room,
                'event' => $event,
                'data'  => $data,
            ], JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            Log::error('SocketService emit failed: ' . $e->getMessage());
        }
    }

    public static function seatLocked(int $showtimeId, int $seatId, int $userId): void
    {
        self::emit("showtime:{$showtimeId}", 'seat:locked', [
            'showtimeId' => $showtimeId,
            'seatId'     => $seatId,
            'userId'     => $userId,
        ]);
    }

    public static function seatUnlocked(int $showtimeId, int $seatId): void
    {
        self::emit("showtime:{$showtimeId}", 'seat:unlocked', [
            'showtimeId' => $showtimeId,
            'seatId'     => $seatId,
        ]);
    }

    public static function seatBooked(int $showtimeId, int $seatId, int $userId = 0): void
    {
        self::emit("showtime:{$showtimeId}", 'seat:booked', [
            'showtimeId' => $showtimeId,
            'seatId'     => $seatId,
            'userId'     => $userId,
        ]);
    }

    public static function orderPaid(int $showtimeId, array $order): void
    {
        self::emit("showtime:{$showtimeId}", 'order:paid', $order);
    }

    /**
     * 🔥 Đơn hàng mới → broadcast cho STAFF VÀ ADMIN
     */
    public static function orderCreated(array $order): void
    {
        // Staff nhận thông báo
        self::emit('staff:orders', 'order:created', $order);
        // 🔥 Admin cũng nhận thông báo
        self::emit('admin:orders', 'order:created', $order);
    }

    /**
     * 🔥 Đơn hàng đã thanh toán → broadcast cho STAFF VÀ ADMIN
     */
    public static function orderPaidNotify(array $order): void
    {
        self::emit('staff:orders', 'order:paid', $order);
        self::emit('admin:orders', 'order:paid', $order);
    }

    public static function broadcast(string $event, array $data = []): void
    {
        try {
            Redis::connection()->publish(self::CHANNEL, json_encode([
                'room'  => '*',
                'event' => $event,
                'data'  => $data,
            ], JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            Log::error('SocketService broadcast failed: ' . $e->getMessage());
        }
    }
}