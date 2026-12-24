<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Carbon\Carbon;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'OrderId' => $this->OrderId,
            'UserId' => $this->UserId,
            'OrderDate' => $this->OrderDate ? Carbon::parse($this->OrderDate)->format('Y-m-d H:i:s') : null,
            'TotalAmount' => $this->TotalAmount,
            'PromotionId' => $this->PromotionId,
            'Status' => $this->Status,
            'CreatedBy' => $this->CreatedBy,
            'UpdatedBy' => $this->UpdatedBy,
            'CreatedAt' => $this->CreatedAt ? Carbon::parse($this->CreatedAt)->format('Y-m-d H:i:s') : null,
            'UpdatedAt' => $this->UpdatedAt ? Carbon::parse($this->UpdatedAt)->format('Y-m-d H:i:s') : null,

            // Thông tin khách hàng
            'user' => $this->whenLoaded('user'),

            // Chi tiết đơn hàng
            'orderDetails' => $this->whenLoaded('orderDetails', function () {
                return $this->orderDetails->map(function ($detail) {
                    $ticketData = null;
                    
                    if ($detail->ticket) {
                        $showtime = $detail->ticket->showtime;
                        
                        $ticketData = [
                            'TicketId' => $detail->ticket->TicketId,
                            'SeatId' => $detail->ticket->SeatId,
                            'Status' => $detail->ticket->Status,
                            
                            // Thông tin ghế
                            'seat' => $detail->ticket->seat ? [
                                'SeatId' => $detail->ticket->seat->SeatId,
                                'Row' => $detail->ticket->seat->Row,
                                'Number' => $detail->ticket->seat->Number,
                                'SeatType' => $detail->ticket->seat->SeatType,
                            ] : null,
                            
                            // Thông tin suất chiếu & phim
                            'showtime' => $showtime ? [
                                'ShowtimeId' => $showtime->ShowtimeId,
                                'StartTime' => $showtime->StartTime ? Carbon::parse($showtime->StartTime)->format('Y-m-d H:i:s') : null,
                                'EndTime' => $showtime->EndTime ? Carbon::parse($showtime->EndTime)->format('Y-m-d H:i:s') : null,
                                'Price' => $showtime->Price,
                                'movie' => $showtime->movie ? [
                                    'MovieId' => $showtime->movie->MovieId,
                                    'Title' => $showtime->movie->Title,
                                    'PosterUrl' => $showtime->movie->PosterUrl,
                                ] : null,
                                
                                // Thông tin phòng & rạp (Kiểm tra an toàn từng cấp)
                                'room' => $showtime->room ? [
                                    'RoomId' => $showtime->room->RoomId,
                                    'Name' => $showtime->room->Name,
                                    'RoomType' => $showtime->room->RoomType,
                                    'cinema' => ($showtime->room->cinema) ? [
                                        'CinemaId' => $showtime->room->cinema->CinemaId,
                                        'Name' => $showtime->room->cinema->Name,
                                        'Address' => $showtime->room->cinema->Address,
                                    ] : null,
                                ] : null,
                            ] : null,
                        ];
                    }

                    return [
                        'OrderDetailId' => $detail->OrderDetailId,
                        'OrderId' => $detail->OrderId,
                        'TicketId' => $detail->TicketId,
                        'ItemId' => $detail->ItemId,
                        'Quantity' => $detail->Quantity,
                        'Price' => $detail->Price,
                        'Status' => $detail->Status,
                        'ticket' => $ticketData,
                        'foodanddrink' => $detail->foodanddrink,
                    ];
                });
            }),

            // Thanh toán
            'payments' => $this->whenLoaded('payments'),
        ];
    }
}