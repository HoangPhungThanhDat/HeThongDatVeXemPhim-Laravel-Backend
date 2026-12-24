<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'TicketId'    => $this->TicketId,
            'ShowtimeId'  => $this->ShowtimeId,
            'SeatId'      => $this->SeatId,
            'UserId'      => $this->UserId,
            'Status'      => $this->Status,
            'BookingTime' => $this->BookingTime?->format('d-m-Y H:i:s'),
            'CreatedAt'   => $this->CreatedAt?->format('d-m-Y H:i:s'),

            // ─── User ──────────────────────────────────────────
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'UserId'      => $this->user->UserId,
                'FullName'    => $this->user->FullName,
                'Email'       => $this->user->Email,
                'PhoneNumber' => $this->user->PhoneNumber,
            ] : null),

            // ─── Seat ──────────────────────────────────────────
            'seat' => $this->whenLoaded('seat', fn () => $this->seat ? [
                'SeatId'    => $this->seat->SeatId,
                'Row'       => $this->seat->Row,
                'Number'    => $this->seat->Number,
                'SeatType'  => $this->seat->SeatType,
                'SeatLabel' => $this->seat->Row . $this->seat->Number,
            ] : null),

            // ─── Showtime ──────────────────────────────────────
            'showtime' => $this->whenLoaded('showtime', function () {
                $st = $this->showtime;
                if (!$st) return null;

                $movie = $st->relationLoaded('movie') ? $st->movie : null;
                $room  = $st->relationLoaded('room')  ? $st->room  : null;

                return [
                    'ShowtimeId' => $st->ShowtimeId,
                    'StartTime'  => $st->StartTime,
                    'EndTime'    => $st->EndTime,
                    'Price'      => $st->Price,
                    'Status'     => $st->Status,
                    'MovieTitle' => $movie->Title ?? null,
                    'movie' => $movie ? [
                        'MovieId'   => $movie->MovieId,
                        'Title'     => $movie->Title,
                        'PosterUrl' => $movie->PosterUrl,
                        'Duration'  => $movie->Duration,
                    ] : null,
                    'room' => $room ? [
                        'RoomId'     => $room->RoomId,
                        'Name'       => $room->Name,
                        'RoomName'   => $room->Name,
                        'CinemaName' => $room->cinema->CinemaName ?? null,
                    ] : null,
                ];
            }),

            // ─── Combo / Order details ─────────────────────────
            'orderDetails' => $this->whenLoaded('orderdetails', function () {
                return $this->orderdetails->map(fn ($detail) => [
                    'OrderDetailId' => $detail->OrderDetailId,
                    'ItemId'        => $detail->ItemId,
                    'Quantity'      => $detail->Quantity ?? 1,
                    'Price'         => $detail->Price ?? 0,
                    'item' => $detail->relationLoaded('item') && $detail->item ? [
                        'ItemName' => $detail->item->Name,
                        'Name'     => $detail->item->Name,
                        'ImageUrl' => $detail->item->ImageUrl ?? null,
                    ] : null,
                ]);
            }),
        ];
    }
}