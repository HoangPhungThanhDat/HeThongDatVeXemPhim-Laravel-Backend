<?php

namespace App\Services;

use App\Models\Showtimeseat;
use App\Repositories\OrderRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class OrderService
{
    protected $orderRepository;

    const SEAT_STATUS_RESERVED = 'Reserved';
    const VAT_RATE = 0.08;

    public function __construct(OrderRepository $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }

    public function getAllFormatted() { return $this->orderRepository->getAllFormatted(); }
    public function getAll() { return $this->orderRepository->getAll(); }
    public function getById($id) { return $this->orderRepository->getById($id); }
    public function getOrderDetails($OrderId) { return $this->orderRepository->getOrderDetails($OrderId); }
    public function getMyOrders($userId, $limit = 10) { return $this->orderRepository->getMyOrders($userId, $limit); }
    public function checkOrderOwnership($orderId, $userId) { return $this->orderRepository->checkOrderOwnership($orderId, $userId); }
    public function getUserOrders($userId) { return $this->orderRepository->getUserOrders($userId); }

    public function create(array $data)
    {
        if (Auth::check()) $data['CreatedBy'] = Auth::user()->UserId;
        $data['CreatedAt'] = now();
        $data['UpdatedAt'] = now();
        return $this->orderRepository->create($data);
    }

    public function update($id, array $data)
    {
        if (Auth::check()) $data['UpdatedBy'] = Auth::user()->UserId;
        $data['UpdatedAt'] = now();
        return $this->orderRepository->update($id, $data);
    }

    public function delete($id) { return $this->orderRepository->delete($id); }

    /**
     * Bán vé tại quầy (Tích hợp Redis Lock + Realtime Broadcast)
     */
    public function counterSale(array $validated, int $staffId): array
    {
        $result = DB::transaction(function () use ($validated, $staffId) {

            $showtime = $this->orderRepository->lockShowtime($validated['ShowtimeId']);
            $seatIds = array_map('intval', $validated['SeatIds']);

            $locks = [];
            try {
                foreach ($seatIds as $seatId) {
                    $lock = $this->orderRepository->lockSeatForShowtime($showtime->ShowtimeId, $seatId);

                    if (!$lock->block(3)) {
                        throw ValidationException::withMessages([
                            'SeatIds' => ["Ghế ID {$seatId} đang được người khác giữ. Vui lòng thử lại sau."]
                        ]);
                    }
                    $locks[] = $lock;
                }

                $seats = $this->orderRepository->lockSeatsInRoom($seatIds, $showtime->RoomId);

                if ($seats->count() !== count($seatIds)) {
                    throw ValidationException::withMessages([
                        'SeatIds' => ['Có ghế không thuộc phòng chiếu của suất chiếu này.']
                    ]);
                }

                // 🔥 Check Status ghế: chấp nhận Available | Held | Reserved
                $allowedStatuses = ['Available', 'Held', 'Reserved'];

                foreach ($seats as $seat) {
                    $showtimeSeat = Showtimeseat::where('ShowtimeId', $showtime->ShowtimeId)
                        ->where('SeatId', $seat->SeatId)
                        ->first();

                    if (!$showtimeSeat) {
                        throw ValidationException::withMessages([
                            'SeatIds' => ["Ghế {$seat->Row}{$seat->Number} không tồn tại trong suất chiếu."],
                        ]);
                    }

                    if (!in_array($showtimeSeat->Status, $allowedStatuses, true)) {
                        throw ValidationException::withMessages([
                            'SeatIds' => ["Ghế {$seat->Row}{$seat->Number} không còn trống."],
                        ]);
                    }
                }

                $existingTickets = $this->orderRepository->lockExistingTickets($showtime->ShowtimeId, $seatIds);
                if ($existingTickets->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'SeatIds' => ['Một hoặc nhiều ghế đã từng được tạo vé cho suất chiếu này.']
                    ]);
                }

                $ticketPrice = (float) $showtime->Price;
                $ticketSubtotal = $ticketPrice * count($seatIds);
                [$comboLines, $comboSubtotal] = $this->resolveCombos($validated['Combos'] ?? []);
                $subTotal = $ticketSubtotal + $comboSubtotal;
                $vat = round($subTotal * self::VAT_RATE);
                $totalAmount = $subTotal + $vat;

                $order = $this->orderRepository->createOrder([
                    'UserId' => $validated['UserId'] ?? null,
                    'OrderDate' => now(),
                    'TotalAmount' => $totalAmount,
                    'PromotionId' => null,
                    'Status' => 'Paid',
                    'CreatedBy' => $staffId,
                    'UpdatedBy' => $staffId,
                ]);

                $createdTickets = [];
                foreach ($seats as $seat) {
                    $ticket = $this->orderRepository->createTicket([
                        'ShowtimeId' => $showtime->ShowtimeId,
                        'SeatId' => $seat->SeatId,
                        'UserId' => $validated['UserId'] ?? null,
                        'BookingTime' => now(),
                        'Status' => 'Paid',
                        'CreatedBy' => $staffId,
                        'UpdatedBy' => $staffId,
                    ]);

                    $this->orderRepository->upsertShowtimeSeat(
                        $showtime->ShowtimeId,
                        $seat->SeatId,
                        self::SEAT_STATUS_RESERVED,
                        $staffId
                    );

                    // 🔥 Broadcast realtime: ghế đã bán
                    $showtimeSeat = Showtimeseat::where('ShowtimeId', $showtime->ShowtimeId)
                        ->where('SeatId', $seat->SeatId)
                        ->first();

                    if ($showtimeSeat) {
                        try {
                            SeatHoldService::release((int) $showtimeSeat->ShowtimeSeatId);
                            SocketService::seatBooked(
                                (int) $showtime->ShowtimeId,
                                (int) $showtimeSeat->ShowtimeSeatId,
                                (int) ($validated['UserId'] ?? $staffId)
                            );
                        } catch (\Throwable $e) {
                            Log::error('Broadcast seat booked failed: ' . $e->getMessage());
                        }
                    }

                    $this->orderRepository->createOrderDetail([
                        'OrderId'    => $order->OrderId,
                        'TicketId'   => $ticket->TicketId,
                        'ItemId'     => null,
                        'Quantity'   => 1,
                        'Price'      => $ticketPrice,
                        'Status'     => 'Active',
                        'CreatedBy'  => $staffId,
                        'UpdatedBy'  => $staffId,
                    ]);

                    $createdTickets[] = [
                        'TicketId' => $ticket->TicketId,
                        'SeatId'   => $seat->SeatId,
                        'SeatName' => $seat->Row . $seat->Number,
                    ];
                }

                foreach ($comboLines as $line) {
                    $this->orderRepository->createOrderDetail([
                        'OrderId'   => $order->OrderId,
                        'TicketId'  => null,
                        'ItemId'    => $line['item']->ItemId,
                        'Quantity'  => $line['quantity'],
                        'Price'     => $line['price'],
                        'Status'    => 'Active',
                        'CreatedBy' => $staffId,
                        'UpdatedBy' => $staffId,
                    ]);
                }

                $this->orderRepository->createPayment([
                    'OrderId'       => $order->OrderId,
                    'TicketId'      => null,
                    'Amount'        => $totalAmount,
                    'PaymentMethod' => $validated['PaymentMethod'],
                    'PaymentStatus' => 'Success',
                    'Status'        => 'Active',
                    'CreatedBy'     => $staffId,
                    'UpdatedBy'     => $staffId,
                ]);

                // 🔥 11. BROADCAST: Đơn hàng mới cho Staff
                try {
                    SocketService::orderCreated([
                        'OrderId'       => $order->OrderId,
                        'UserId'        => $validated['UserId'] ?? null,
                        'TotalAmount'   => $totalAmount,
                        'Status'        => 'Paid',
                        'SeatCount'     => count($createdTickets),
                        'PaymentMethod' => $validated['PaymentMethod'],
                        'CreatedAt'     => now()->toIso8601String(),
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Broadcast order created failed: ' . $e->getMessage());
                }

                return [
                    'OrderId'       => $order->OrderId,
                    'TotalAmount'   => $totalAmount,
                    'SubTotal'      => $subTotal,
                    'VAT'           => $vat,
                    'PaymentMethod' => $validated['PaymentMethod'],
                    'tickets'       => $createdTickets,
                ];

            } finally {
                foreach ($locks as $lock) {
                    $lock->release();
                }
            }
        });

        $this->orderRepository->clearCache();
        return $result;
    }

    protected function resolveCombos(array $comboInputs): array
    {
        $comboLines = [];
        $comboSubtotal = 0;

        foreach ($comboInputs as $comboInput) {
            $item = $this->orderRepository->lockFoodAndDrink($comboInput['ItemId']);
            if (!$item->IsAvailable || $item->Status !== 'Active') {
                throw ValidationException::withMessages([
                    'Combos' => ["Combo {$item->Name} hiện không còn kinh doanh."]
                ]);
            }
            $quantity  = (int) $comboInput['Quantity'];
            $unitPrice = (float) $item->Price;
            $comboLines[] = ['item' => $item, 'quantity' => $quantity, 'price' => $unitPrice];
            $comboSubtotal += $unitPrice * $quantity;
        }

        return [$comboLines, $comboSubtotal];
    }
}