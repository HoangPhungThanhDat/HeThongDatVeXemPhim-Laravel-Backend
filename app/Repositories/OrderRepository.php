<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\Orderdetail;
use App\Models\Payment;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Showtimeseat;
use App\Models\Ticket;
use App\Models\Foodanddrink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class OrderRepository
{
    const CACHE_TIME = 60; // 60 giây
    const CACHE_TAG = 'orders';

    // ═══════════════════════════════════════════════════════════════
    // READ (CÓ CACHE REDIS)
    // ═══════════════════════════════════════════════════════════════

    public function getAllFormatted()
    {
        return Cache::tags([self::CACHE_TAG])->remember('orders_all_formatted', self::CACHE_TIME, function () {
            $orders = Order::with([
                'user',
                'promotion',
                'orderDetails.ticket.showtime.movie',
                'orderDetails.ticket.showtime.room.cinema',
                'orderDetails.ticket.seat',
                'orderDetails.foodanddrink',
            ])->orderBy('OrderDate', 'desc')->get();

            return $orders->map(function ($order) {
                $tickets = [];
                $foods = [];
                $seats = [];

                foreach ($order->orderDetails as $detail) {
                    if ($detail->ticket) {
                        $t = $detail->ticket;
                        $tickets[] = $t;
                        if ($t->seat) {
                            $seats[] = $t->seat->Row . $t->seat->Number;
                        }
                    }
                    if ($detail->foodanddrink) {
                        $foods[] = $detail->foodanddrink;
                    }
                }

                $firstTicket = $tickets[0] ?? null;
                $showtime = $firstTicket->showtime ?? null;
                $movie = $showtime->movie ?? null;
                $room = $showtime->room ?? null;
                $cinema = $room->cinema ?? null;

                return [
                    'OrderId' => $order->OrderId,
                    'OrderDate' => $order->OrderDate,
                    'TotalAmount' => $order->TotalAmount,
                    'Status' => $order->Status,
                    'PaymentStatus' => $order->Status === 'Paid' ? 'Success' : 'Pending',
                    'PaymentMethod' => 'Chuyển khoản',
                    'Note' => $order->Note,
                    'refundStatus' => $order->RefundStatus ?? null,
                    'refundReason' => $order->RefundNote ?? '',
                    'User' => [
                        'FullName' => $order->user->FullName ?? 'Khách hàng',
                        'Email' => $order->user->Email ?? '',
                        'PhoneNumber' => $order->user->PhoneNumber ?? 'Chưa có SĐT',
                    ],
                    'Movie' => $movie ? ['Title' => $movie->Title] : null,
                    'Cinema' => $cinema ? ['Name' => $cinema->Name] : null,
                    'Room' => $room ? ['Name' => $room->Name, 'RoomType' => $room->RoomType] : null,
                    'Showtime' => $showtime ? ['StartTime' => $showtime->StartTime] : null,
                    'Seats' => $seats,
                    'Tickets' => $tickets,
                    'Foods' => $foods,
                ];
            });
        });
    }

    public function getAll()
    {
        return Cache::tags([self::CACHE_TAG])->remember('orders_all', self::CACHE_TIME, function () {
            return Order::with([
                'user',
                'promotion',
                'orderDetails.ticket.showtime.movie',
                'orderDetails.ticket.showtime.room.cinema',
                'orderDetails.ticket.seat',
                'orderDetails.foodanddrink',
                'payments'
            ])->orderByDesc('OrderDate')->get();
        });
    }

    public function getById($id)
    {
        return Cache::tags([self::CACHE_TAG])->remember("order_detail_{$id}", self::CACHE_TIME, function () use ($id) {
            return Order::with([
                'user',
                'promotion',
                'orderDetails.ticket.showtime.movie',
                'orderDetails.ticket.showtime.room.cinema',
                'orderDetails.ticket.seat',
                'orderDetails.foodanddrink',
                'payments'
            ])->findOrFail($id);
        });
    }

    public function getOrderDetails($OrderId)
    {
        return Cache::tags([self::CACHE_TAG])->remember("order_full_detail_{$OrderId}", self::CACHE_TIME, function () use ($OrderId) {
            $order = Order::with([
                'user:UserId,FullName,Email,PhoneNumber',
                'promotion:PromotionId,Code,Title,DiscountValue,DiscountType',
                'orderDetails' => fn($q) => $q->select('OrderDetailId', 'OrderId', 'TicketId', 'ItemId', 'Price', 'Quantity'),
                'orderDetails.ticket' => fn($q) => $q->select('TicketId', 'ShowtimeId', 'SeatId', 'Status', 'BookingTime'),
                'orderDetails.ticket.showtime' => fn($q) => $q->select('ShowtimeId', 'MovieId', 'RoomId', 'StartTime', 'EndTime', 'Price'),
                'orderDetails.ticket.showtime.movie' => fn($q) => $q->select('MovieId', 'Title', 'Duration', 'PosterUrl'),
                'orderDetails.ticket.showtime.room' => fn($q) => $q->select('RoomId', 'Name', 'RoomType', 'CinemaId'),
                'orderDetails.ticket.showtime.room.cinema' => fn($q) => $q->select('CinemaId', 'Name', 'Address', 'City', 'Phone'),
                'orderDetails.ticket.seat' => fn($q) => $q->select('SeatId', 'Row', 'Number', 'SeatType'),
                'orderDetails.foodanddrink' => fn($q) => $q->select('ItemId', 'Name', 'Price', 'ImageUrl'),
            ])->find($OrderId);

            if (!$order) return null;

            $data = [
                'OrderId' => $order->OrderId,
                'OrderDate' => $order->OrderDate ? date('Y-m-d H:i:s', strtotime($order->OrderDate)) : null,
                'TotalAmount' => $order->TotalAmount,
                'Status' => $order->Status,
                'customer' => [
                    'UserId' => $order->user->UserId ?? null,
                    'FullName' => $order->user->FullName ?? 'Khách hàng không xác định',
                    'Email' => $order->user->Email ?? null,
                    'PhoneNumber' => $order->user->PhoneNumber ?? null,
                ],
                'promotion' => $order->promotion ? [
                    'Code' => $order->promotion->Code,
                    'Title' => $order->promotion->Title,
                    'DiscountValue' => $order->promotion->DiscountValue,
                ] : null,
                'tickets' => [],
                'food_and_drinks' => [],
            ];

            $subTotal = 0;

            foreach ($order->orderDetails as $detail) {
                if ($detail->TicketId && $detail->ticket) {
                    $ticket = $detail->ticket;
                    $showtime = $ticket->showtime;
                    $movie = $showtime ? $showtime->movie : null;
                    $room = $showtime ? $showtime->room : null;
                    $cinema = $room ? $room->cinema : null;

                    $subTotal += $detail->Price;

                    $data['tickets'][] = [
                        'TicketId' => $ticket->TicketId,
                        'Price' => $detail->Price,
                        'Status' => $ticket->Status,
                        'BookingTime' => $ticket->BookingTime ? date('Y-m-d H:i:s', strtotime($ticket->BookingTime)) : null,
                        'showtime' => $showtime ? [
                            'StartTime' => $showtime->StartTime ? date('Y-m-d H:i:s', strtotime($showtime->StartTime)) : null,
                            'EndTime' => $showtime->EndTime ? date('Y-m-d H:i:s', strtotime($showtime->EndTime)) : null,
                            'Price' => $showtime->Price,
                        ] : null,
                        'movie' => $movie ? [
                            'MovieId' => $movie->MovieId,
                            'Title' => $movie->Title,
                            'Duration' => $movie->Duration,
                            'PosterUrl' => $movie->PosterUrl,
                        ] : null,
                        'seat' => $ticket->seat ? [
                            'SeatId' => $ticket->seat->SeatId,
                            'Row' => $ticket->seat->Row,
                            'Number' => $ticket->seat->Number,
                            'SeatType' => $ticket->seat->SeatType,
                        ] : null,
                        'room' => $room ? [
                            'RoomId' => $room->RoomId,
                            'Name' => $room->Name,
                            'RoomType' => $room->RoomType,
                        ] : null,
                        'cinema' => $cinema ? [
                            'CinemaId' => $cinema->CinemaId,
                            'Name' => $cinema->Name,
                            'Address' => $cinema->Address,
                            'City' => $cinema->City,
                            'Phone' => $cinema->Phone,
                        ] : null,
                    ];
                }

                if ($detail->ItemId && $detail->foodanddrink) {
                    $subTotal += $detail->Price * $detail->Quantity;
                    $data['food_and_drinks'][] = [
                        'ItemId' => $detail->foodanddrink->ItemId,
                        'Name' => $detail->foodanddrink->Name,
                        'Price' => $detail->foodanddrink->Price,
                        'Quantity' => $detail->Quantity,
                        'TotalPrice' => $detail->Price * $detail->Quantity,
                        'ImageUrl' => $detail->foodanddrink->ImageUrl,
                    ];
                }
            }

            $discount = 0;
            if ($order->promotion) {
                if ($order->promotion->DiscountType === 'Percentage') {
                    $discount = ($subTotal * $order->promotion->DiscountValue) / 100;
                } else {
                    $discount = $order->promotion->DiscountValue;
                }
            }

            $data['summary'] = [
                'sub_total' => $subTotal,
                'discount' => $discount,
                'final_total' => $subTotal - $discount,
                'total_tickets' => count($data['tickets']),
                'total_food_items' => count($data['food_and_drinks']),
            ];

            return $data;
        });
    }

    public function getMyOrders($userId, $limit = 10)
    {
        $orders = Order::with([
            'user',
            'promotion',
            'orderDetails.ticket.showtime.movie',
            'orderDetails.ticket.seat',
            'orderDetails.foodanddrink',
        ])
            ->where('UserId', $userId)
            ->orderBy('OrderDate', 'desc')
            ->paginate($limit);

        $result = [];
        foreach ($orders->items() as $order) {
            $movieNames = $order->orderDetails
                ->map(fn($d) => $d->ticket?->showtime?->movie?->Title)
                ->filter()
                ->unique()
                ->implode(', ');

            $result[] = [
                'OrderId' => $order->OrderId,
                'OrderDate' => $order->OrderDate ? date('Y-m-d H:i:s', strtotime($order->OrderDate)) : null,
                'TotalAmount' => $order->TotalAmount,
                'Status' => $order->Status,
                'customer' => ['FullName' => $order->user->FullName ?? null],
                'total_tickets' => $order->orderDetails->whereNotNull('TicketId')->count(),
                'total_food_items' => $order->orderDetails->whereNotNull('ItemId')->count(),
                'MovieName' => $movieNames ?: '—',
            ];
        }

        return [
            'data' => $result,
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
            ],
        ];
    }

    public function checkOrderOwnership($orderId, $userId)
    {
        return Order::where('OrderId', $orderId)->where('UserId', $userId)->exists();
    }

    public function getUserOrders($userId)
    {
        $orders = Order::with([
            'user',
            'promotion',
            'orderDetails.ticket.showtime.movie',
            'orderDetails.ticket.seat',
            'orderDetails.foodanddrink',
        ])
            ->where('UserId', $userId)
            ->orderBy('OrderDate', 'desc')
            ->get();

        if ($orders->isEmpty()) return null;

        return $orders->map(fn($order) => [
            'OrderId' => $order->OrderId,
            'OrderDate' => $order->OrderDate ? date('Y-m-d H:i:s', strtotime($order->OrderDate)) : null,
            'TotalAmount' => $order->TotalAmount,
            'Status' => $order->Status,
            'customer' => [
                'FullName' => $order->user->FullName ?? null,
                'Email' => $order->user->Email ?? null,
            ],
            'total_tickets' => $order->orderDetails->whereNotNull('TicketId')->count(),
        ])->toArray();
    }

    // ═══════════════════════════════════════════════════════════════
    // WRITE
    // ═══════════════════════════════════════════════════════════════

    public function create(array $data)
    {
        $order = Order::create($data);
        $this->clearCache();
        return $order;
    }

    public function update($id, array $data)
    {
        $order = Order::findOrFail($id);
        $order->update($data);
        $this->clearCache($id);
        return $order;
    }

    public function delete($id)
    {
        $order = Order::findOrFail($id);
        $result = $order->delete();
        $this->clearCache($id);
        return $result;
    }

    // ═══════════════════════════════════════════════════════════════
    // REDIS LOCK - CHỐNG BÁN TRÙNG GHẾ
    // ═══════════════════════════════════════════════════════════════

    /**
     * Tạo khóa Redis cho ghế (ngăn 2 người bán cùng lúc)
     */
    public function lockSeatForShowtime(int $showtimeId, int $seatId)
    {
        $lockKey = "lock_seat_{$showtimeId}_{$seatId}";
        return Cache::lock($lockKey, 10); // Giữ khóa 10 giây
    }

    public function lockShowtime(int $showtimeId): Showtime
    {
        return Showtime::where('ShowtimeId', $showtimeId)->lockForUpdate()->firstOrFail();
    }

    public function lockSeatsInRoom(array $seatIds, int $roomId)
    {
        return Seat::whereIn('SeatId', $seatIds)->where('RoomId', $roomId)->lockForUpdate()->get();
    }

    public function lockExistingTickets(int $showtimeId, array $seatIds)
    {
        return Ticket::where('ShowtimeId', $showtimeId)->whereIn('SeatId', $seatIds)->lockForUpdate()->get();
    }

    public function lockFoodAndDrink(int $itemId): Foodanddrink
    {
        return Foodanddrink::where('ItemId', $itemId)->lockForUpdate()->firstOrFail();
    }

    public function createOrder(array $data): Order { return Order::create($data); }
    public function createTicket(array $data): Ticket { return Ticket::create($data); }
    public function createOrderDetail(array $data): Orderdetail { return Orderdetail::create($data); }
    public function createPayment(array $data): Payment { return Payment::create($data); }

    public function upsertShowtimeSeat(int $showtimeId, int $seatId, string $status, int $staffId): Showtimeseat
    {
        $showtimeSeat = Showtimeseat::firstOrNew([
            'ShowtimeId' => $showtimeId,
            'SeatId' => $seatId,
        ]);

        $showtimeSeat->Status = $status;
        $showtimeSeat->UpdatedAt = now();
        $showtimeSeat->UpdatedBy = $staffId;

        if (!$showtimeSeat->exists) {
            $showtimeSeat->CreatedAt = now();
            $showtimeSeat->CreatedBy = $staffId;
        }

        $showtimeSeat->save();
        return $showtimeSeat;
    }

    /**
     * Xóa cache bằng Redis Tags
     */
    public function clearCache($id = null)
    {
        Cache::tags([self::CACHE_TAG])->flush();
    }
}