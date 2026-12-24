<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\StoreShowtimeseatRequest;
use App\Http\Resources\ShowtimeseatResource;
use App\Http\Controllers\Controller;
use App\Services\ShowtimeseatService;
use App\Services\SeatHoldService;

class ShowtimeseatController extends Controller
{
    protected $showtimeseatService;

    public function __construct(ShowtimeseatService $showtimeseatService)
    {
        $this->showtimeseatService = $showtimeseatService;
    }

    public function index()
    {
        $showtimeseats = $this->showtimeseatService->getAll();
        return ShowtimeseatResource::collection($showtimeseats);
    }

    public function getPaged(Request $request): JsonResponse
    {
        $page       = max(1, (int) $request->query('page',  1));
        $limit      = min(100, max(1, (int) $request->query('limit', 20)));
        $showtimeId = $request->query('showtime_id', '');
        $status     = $request->query('status', '');

        $result = $this->showtimeseatService->getPaged($page, $limit, $showtimeId, $status);

        return response()->json([
            'data'       => ShowtimeseatResource::collection($result['data']),
            'total'      => $result['total'],
            'page'       => $result['page'],
            'limit'      => $result['limit'],
            'totalPages' => $result['totalPages'],
        ]);
    }

    public function store(StoreShowtimeseatRequest $request)
    {
        $showtimeseat = $this->showtimeseatService->create($request->validated());
        return new ShowtimeseatResource($showtimeseat);
    }

    public function show($ShowtimeSeatId)
    {
        $showtimeseat = $this->showtimeseatService->getById($ShowtimeSeatId);
        return new ShowtimeseatResource($showtimeseat);
    }

    public function update(StoreShowtimeseatRequest $request, $ShowtimeSeatId)
    {
        $showtimeseat = $this->showtimeseatService->update($ShowtimeSeatId, $request->validated());

        // 🔥 Trả thêm expiredAt khi Status = Held
        $expiredAt = null;
        if ($showtimeseat->Status === 'Held') {
            $hold = SeatHoldService::get((int) $showtimeseat->ShowtimeSeatId);
            $expiredAt = $hold['expiredAt'] ?? null;
        }

        return response()->json([
            'data'      => new ShowtimeseatResource($showtimeseat),
            'expiredAt' => $expiredAt,
        ]);
    }

    public function destroy($ShowtimeSeatId)
    {
        $this->showtimeseatService->delete($ShowtimeSeatId);
        return response()->json(['message' => 'showtimeseat deleted successfully']);
    }

    public function getSeatsByShowtime($showtimeId)
    {
        $seats = $this->showtimeseatService->getSeatsByShowtimeId($showtimeId);

        return response()->json([
            'success' => true,
            'data'    => $seats,
        ]);
    }

    /**
     * 🔥 MỚI: Lấy danh sách ghế đang Held của 1 showtime
     * Dùng khi client F5 để đồng bộ lại trạng thái
     */
    public function getHeldSeats($showtimeId): JsonResponse
    {
        $heldSeats = SeatHoldService::getHeldSeatsForShowtime((int) $showtimeId);

        return response()->json([
            'success' => true,
            'data'    => $heldSeats,
        ]);
    }

    public function generateSeats($showtimeId): JsonResponse
    {
        $result = $this->showtimeseatService->generateSeatsForShowtime($showtimeId);

        if (isset($result['error'])) {
            return response()->json($result, 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Tạo ghế tự động thành công!',
        ]);
    }
}