<?php

namespace App\Services;

use App\Repositories\TicketRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    protected $repository;

    // ENUM showtimeseats.Status: Available, Reserved, Broken, Inactive
    const SEAT_STATUS_RESERVED = 'Reserved';
    const SEAT_STATUS_AVAILABLE = 'Available';

    // Trạng thái vé coi như "đã bán thành công" → chiếm ghế (Dựa theo ENUM CSDL: Pending, Paid, Cancelled)
    const TICKET_PAID_STATUSES = ['Paid'];

    public function __construct(TicketRepository $repository)
    {
        $this->repository = $repository;
    }

    public function getAll()
    {
        return $this->repository->all();
    }

    public function find($TicketId)
    {
        return $this->repository->find($TicketId);
    }

    /**
     * ✅ Tra cứu vé theo mã QR
     */
    public function findByTicketCode($ticketCode)
    {
        return $this->repository->findByCode($ticketCode);
    }

    /**
     * Tạo vé — có transaction + kiểm tra ghế + đổi trạng thái ghế
     */
    public function create(array $data)
    {
        $staffId = Auth::check() ? Auth::user()->UserId : null;

        $ticket = DB::transaction(function () use ($data, $staffId) {

            // 1. Lock ghế của suất chiếu
            $showtimeSeat = $this->repository->lockShowtimeSeat(
                $data['ShowtimeId'],
                $data['SeatId']
            );

            if (!$showtimeSeat) {
                throw ValidationException::withMessages([
                    'SeatId' => 'Không tìm thấy ghế thuộc suất chiếu này.',
                ]);
            }

            // 2. Ghế phải còn Available
            if ($showtimeSeat->Status !== self::SEAT_STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'SeatId' => 'Ghế đã được giữ hoặc bán.',
                ]);
            }

            // 3. Tạo vé (bảng tickets không có Price/OrderDetailId)
            $payload = [
                'ShowtimeId'  => $data['ShowtimeId'],
                'SeatId'      => $data['SeatId'],
                'UserId'      => $data['UserId'] ?? null,
                'BookingTime' => $data['BookingTime'] ?? now(),
                'Status'      => $data['Status'] ?? 'Paid', // Mặc định tạo vé xong là Đã thanh toán
                'CreatedAt'   => now(),
                'UpdatedAt'   => now(),
                'CreatedBy'   => $staffId,
                'UpdatedBy'   => $staffId,
            ];

            $ticket = $this->repository->create($payload);

            // 4. Nếu vé đã bán → chiếm ghế (Reserved)
            if (in_array($payload['Status'], self::TICKET_PAID_STATUSES, true)) {
                $this->repository->updateShowtimeSeatStatus(
                    $showtimeSeat,
                    self::SEAT_STATUS_RESERVED,
                    $staffId
                );
            }

            return $ticket;
        });

        $this->repository->clearCache();

        return $ticket;
    }

    public function update($TicketId, array $data)
    {
        $ticket = $this->repository->find($TicketId);
        if (!$ticket) {
            return null;
        }

        $staffId = Auth::check() ? Auth::user()->UserId : null;

        $data['UpdatedBy'] = $staffId;
        $data['UpdatedAt'] = now();

        $updated = $this->repository->update($ticket, $data);

        $this->repository->clearCache($TicketId);

        return $updated;
    }

    public function delete($TicketId)
    {
        $ticket = $this->repository->find($TicketId);
        if (!$ticket) {
            return null;
        }

        $result = $this->repository->delete($ticket);
        $this->repository->clearCache($TicketId);

        return $result;
    }

    /**
     * ✅ Check-in vé — transaction + lock + validate trạng thái
     * Trả về [success, code, message, ticket] để Controller xử lý.
     */
    public function checkIn($TicketId)
    {
        return DB::transaction(function () use ($TicketId) {

            $ticket = \App\Models\Ticket::where('TicketId', $TicketId)
                ->lockForUpdate()
                ->first();

            if (!$ticket) {
                return [
                    'success' => false,
                    'code'    => 404,
                    'message' => 'Không tìm thấy vé.',
                    'ticket'  => null,
                ];
            }

            // Nếu trạng thái là Cancelled (đã dùng để check-in trước đó)
            if ($ticket->Status === 'Cancelled') {
                return [
                    'success' => false,
                    'code'    => 409,
                    'message' => 'Vé này đã được check-in trước đó.',
                    'ticket'  => $ticket,
                ];
            }

            // Chỉ cho phép check-in nếu vé đã thanh toán (Paid)
            if (!in_array($ticket->Status, self::TICKET_PAID_STATUSES)) {
                return [
                    'success' => false,
                    'code'    => 422,
                    'message' => 'Vé không hợp lệ hoặc chưa thanh toán.',
                    'ticket'  => $ticket,
                ];
            }

            // Đánh dấu vé đã qua sử dụng bằng trạng thái Cancelled (do CSDL không có Used)
            $ticket->Status = 'Cancelled'; 
            $ticket->UpdatedAt = now();

            $userId = Auth::guard('api')->user()?->UserId;
            if ($userId) {
                $ticket->UpdatedBy = $userId;
            }

            $ticket->save();

            $this->repository->clearCache($TicketId);

            // Load lại quan hệ để Resource trả đủ thông tin
            $ticket->load(['showtime.movie', 'showtime.room', 'seat', 'user']);

            return [
                'success' => true,
                'code'    => 200,
                'message' => 'Check-in thành công.',
                'ticket'  => $ticket,
            ];
        });
    }
}