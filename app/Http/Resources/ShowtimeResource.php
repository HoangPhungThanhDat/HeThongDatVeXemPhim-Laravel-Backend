<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowtimeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // 🔥 Lấy room + cinema từ relationship (viết thường cho khớp model)
        $room   = $this->relationLoaded('room') ? $this->room : null;
        $cinema = $room && $room->relationLoaded('cinema') ? $room->cinema : null;

        return [
            'ShowtimeId' => $this->ShowtimeId,
            'MovieId'    => $this->MovieId,
            'RoomId'     => $this->RoomId,

            // 🔥 Cinema info — giúp Frontend filter theo rạp
            'CinemaId'   => $cinema?->CinemaId ?? $room?->CinemaId ?? null,
            'CinemaName' => $cinema?->Name ?? null,
            'RoomName'   => $room?->Name ?? null,

            // Thời gian
            'StartTime' => $this->StartTime ? $this->StartTime->format('Y-m-d H:i:s') : null,
            'EndTime'   => $this->EndTime ? $this->EndTime->format('Y-m-d H:i:s') : null,

            'Price'      => $this->Price,
            'Status'     => $this->Status,
            'CreatedBy'  => $this->CreatedBy,
            'UpdatedBy'  => $this->UpdatedBy,
            'CreatedAt'  => $this->CreatedAt ? $this->CreatedAt->format('Y-m-d H:i:s') : null,
            'UpdatedAt'  => $this->UpdatedAt ? $this->UpdatedAt->format('Y-m-d H:i:s') : null,

            // Quan hệ (chỉ trả khi đã eager load)
            'Movie' => new MovieResource($this->whenLoaded('movie')),
            'Room'  => new RoomResource($this->whenLoaded('room')),
        ];
    }
}