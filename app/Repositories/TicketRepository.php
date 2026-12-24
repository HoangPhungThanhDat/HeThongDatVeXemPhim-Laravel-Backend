<?php

namespace App\Repositories;

use App\Models\Ticket;
use App\Models\Showtimeseat;
use Illuminate\Support\Facades\Cache;

class TicketRepository
{
    const CACHE_TIME = 60;

    /**
     * Lấy tất cả vé (có cache)
     */
    public function all()
    {
        return Cache::remember('tickets_all', self::CACHE_TIME, function () {
            return Ticket::with([
                'showtime:ShowtimeId,MovieId,RoomId,StartTime,Price',
                'showtime.movie:MovieId,Title,PosterUrl,Duration',
                'showtime.room:RoomId,Name',
                'seat:SeatId,Row,Number,SeatType',
                'user:UserId,FullName,Email,PhoneNumber',
            ])->orderBy('CreatedAt', 'desc')->get();
        });
    }

    /**
     * Tìm vé theo ID (có cache)
     */
    public function find($TicketId)
    {
        return Cache::remember(
            "ticket_detail_{$TicketId}",
            self::CACHE_TIME,
            function () use ($TicketId) {
                return Ticket::with([
                    'showtime.movie',
                    'showtime.room',
                    'seat',
                    'user',
                    'orderdetails.item', // ⭐ Eager load combo qua bí danh 'item'
                ])->find($TicketId);
            }
        );
    }

    /**
     * ✅ Tìm vé theo mã QR.
     * Không cache để luôn lấy dữ liệu mới nhất cho check-in.
     */
    public function findByCode($ticketCode)
    {
        // Parse TicketId từ nội dung QR ("123" hoặc "TKT-2024-123")
        $ticketId = $this->extractTicketId($ticketCode);

        if (!$ticketId) {
            return null;
        }

        return Ticket::with([
            'showtime.movie',
            'showtime.room',
            'seat',
            'user',
            'orderdetails.item', // ⭐ Eager load combo qua bí danh 'item'
        ])
            ->where('TicketId', $ticketId)
            ->first();
    }

    /**
     * Parse TicketId từ nội dung QR.
     */
    private function extractTicketId($raw)
    {
        $raw = trim((string) $raw);

        if (ctype_digit($raw)) {
            return (int) $raw;
        }

        if (preg_match('/(\d+)\s*$/', $raw, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Lấy ShowtimeSeat và khóa row (dùng trong transaction của Service)
     */
    public function lockShowtimeSeat($showtimeId, $seatId)
    {
        return Showtimeseat::where('ShowtimeId', $showtimeId)
            ->where('SeatId', $seatId)
            ->lockForUpdate()
            ->first();
    }

    public function create(array $data)
    {
        return Ticket::create($data);
    }

    public function update(Ticket $ticket, array $data)
    {
        $ticket->update($data);
        return $ticket;
    }

    public function delete(Ticket $ticket)
    {
        return $ticket->delete();
    }

    public function updateShowtimeSeatStatus(
        Showtimeseat $showtimeSeat,
        string $status,
        ?int $updatedBy = null
    ) {
        $showtimeSeat->Status = $status;
        if ($updatedBy !== null) {
            $showtimeSeat->UpdatedBy = $updatedBy;
        }
        $showtimeSeat->UpdatedAt = now();
        $showtimeSeat->save();

        return $showtimeSeat;
    }

    public function clearCache($id = null)
    {
        Cache::forget('tickets_all');

        if ($id) {
            Cache::forget("ticket_detail_{$id}");
        }

        Cache::forget('ticket_management_dashboard');
    }
}