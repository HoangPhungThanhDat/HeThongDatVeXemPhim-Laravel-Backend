<?php

namespace App\Services;

use App\Repositories\ShowtimeseatRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ShowtimeseatService
{
    protected $showtimeseatRepository;

    public function __construct(ShowtimeseatRepository $showtimeseatRepository)
    {
        $this->showtimeseatRepository = $showtimeseatRepository;
    }

    public function getAll()
    {
        return $this->showtimeseatRepository->getAll();
    }

    public function getPaged($page, $limit, $showtimeId = '', $status = '')
    {
        return $this->showtimeseatRepository->getPaged($page, $limit, $showtimeId, $status);
    }

    public function getById($id)
    {
        return $this->showtimeseatRepository->getById($id);
    }

    public function create(array $data)
    {
        if (Auth::check()) {
            $data['CreatedBy'] = Auth::user()->UserId;
        }
        $data['CreatedAt'] = now();
        $data['UpdatedAt'] = now();

        $showtimeseat = $this->showtimeseatRepository->create($data);

        $this->broadcastSeatStatus($showtimeseat);

        return $showtimeseat;
    }

    public function update($id, array $data)
    {
        if (Auth::check()) {
            $data['UpdatedBy'] = Auth::user()->UserId;
        }
        $data['UpdatedAt'] = now();

        $showtimeseat = $this->showtimeseatRepository->update($id, $data);

        // 🔥 Lưu / xóa hold trong Redis theo Status
        $status = $data['Status'] ?? $showtimeseat->Status ?? '';
        $seatId = (int) ($showtimeseat->ShowtimeSeatId ?? 0);

        if ($seatId > 0) {
            if ($status === 'Held') {
                $userId = Auth::check() ? (int) Auth::user()->UserId : 0;
                SeatHoldService::hold($seatId, $userId);
            } elseif (in_array($status, ['Available', 'Reserved'], true)) {
                SeatHoldService::release($seatId);
            }
        }

        $this->broadcastSeatStatus($showtimeseat);

        return $showtimeseat;
    }

    public function delete($id)
    {
        $showtimeseat    = $this->showtimeseatRepository->getById($id);
        $showtimeId      = $showtimeseat->ShowtimeId ?? null;
        $showtimeSeatId  = $showtimeseat->ShowtimeSeatId ?? null;

        $result = $this->showtimeseatRepository->delete($id);

        if ($result && $showtimeId && $showtimeSeatId) {
            try {
                SeatHoldService::release((int) $showtimeSeatId);
                SocketService::seatUnlocked((int) $showtimeId, (int) $showtimeSeatId);
            } catch (\Throwable $e) {
                Log::error('Broadcast seat unlock failed: ' . $e->getMessage());
            }
        }

        return $result;
    }

    public function getSeatsByShowtimeId($showtimeId)
    {
        return $this->showtimeseatRepository->getSeatsByShowtimeId($showtimeId);
    }

    public function generateSeatsForShowtime($showtimeId)
    {
        $showtime = $this->showtimeseatRepository->getShowtime($showtimeId);
        if (!$showtime) {
            return ['error' => true, 'message' => 'Không tìm thấy suất chiếu'];
        }

        $createdBy = Auth::check() ? Auth::user()->UserId : null;
        $this->showtimeseatRepository->generateSeatsForShowtime(
            $showtime->ShowtimeId,
            $showtime->RoomId,
            $createdBy
        );

        return ['success' => true];
    }

    /**
     * Broadcast realtime trạng thái ghế
     * Enum DB: Available, Reserved, Held, Broken, Maintenance, Inactive
     */
    private function broadcastSeatStatus($showtimeseat): void
    {
        try {
            $showtimeId     = (int) ($showtimeseat->ShowtimeId ?? 0);
            $showtimeSeatId = (int) ($showtimeseat->ShowtimeSeatId ?? 0);
            $status         = (string) ($showtimeseat->Status ?? '');
            $userId         = Auth::check() ? (int) Auth::user()->UserId : 0;

            if ($showtimeId <= 0 || $showtimeSeatId <= 0) {
                return;
            }

            if (in_array($status, ['Held', 'Reserved', 'Locked', 'Pending'], true)) {
                SocketService::seatLocked($showtimeId, $showtimeSeatId, $userId);
            } elseif (in_array($status, ['Booked', 'Sold', 'Paid'], true)) {
                SocketService::seatBooked($showtimeId, $showtimeSeatId, $userId);
            } elseif (in_array($status, ['Available', 'Empty', 'Free', 'Inactive'], true)) {
                SocketService::seatUnlocked($showtimeId, $showtimeSeatId);
            }
        } catch (\Throwable $e) {
            Log::error('Broadcast seat status failed: ' . $e->getMessage());
        }
    }
}