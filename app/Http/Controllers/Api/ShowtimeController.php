<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreShowtimeRequest;
use App\Http\Resources\ShowtimeResource;
use App\Services\ShowtimeService;
use Illuminate\Http\Request;
use App\Models\Showtime;

/**
 * @group Showtimes
 *
 * APIs for managing showtimes.
 */
class ShowtimeController extends Controller
{
    protected $service;

    public function __construct(ShowtimeService $service)
    {
        $this->service = $service;
        $this->middleware(['auth:api', 'checkrole:Admin'])->only(['store', 'update', 'destroy']);
    }

    public function index()
    {
        return ShowtimeResource::collection($this->service->getAll());
    }

    public function getPaged(Request $request)
    {
        $page   = max(1, (int) $request->query('page',  1));
        $limit  = min(100, max(1, (int) $request->query('limit', 10)));
        $search = $request->query('search', '');
        $status = $request->query('status', '');

        $result = $this->service->getPaged($page, $limit, $search, $status);

        return response()->json([
            'data'       => ShowtimeResource::collection($result['data']),
            'total'      => $result['total'],
            'page'       => $result['page'],
            'limit'      => $result['limit'],
            'totalPages' => $result['totalPages'],
        ]);
    }

    public function store(StoreShowtimeRequest $request)
    {
        $showtime = $this->service->create($request->validated());
        return new ShowtimeResource($showtime);
    }

    public function show($ShowtimeId)
    {
        $showtime = $this->service->find($ShowtimeId);
        if (!$showtime) {
            return response()->json(['message' => 'Showtime not found'], 404);
        }
        return new ShowtimeResource($showtime);
    }

    public function update(StoreShowtimeRequest $request, $ShowtimeId)
    {
        $showtime = $this->service->update($ShowtimeId, $request->validated());
        if (!$showtime) {
            return response()->json(['message' => 'Showtime not found'], 404);
        }
        return new ShowtimeResource($showtime);
    }

    public function destroy($ShowtimeId)
    {
        $deleted = $this->service->delete($ShowtimeId);
        if (!$deleted) {
            return response()->json(['message' => 'Showtime not found'], 404);
        }
        return response()->json(['message' => 'Showtime deleted successfully']);
    }

    /**
     * 🔥 Lấy showtimes theo MovieId
     *
     * - Eager load: movie + room + room.cinema (để có CinemaId + CinemaName)
     * - Hỗ trợ query ?cinemaId=xxx để filter luôn
     * - Sắp xếp theo StartTime tăng dần
     */
    public function getByMovie(Request $request, $movieId)
    {
        $cinemaId = $request->query('cinemaId');

        $query = Showtime::with(['movie', 'room.cinema'])
            ->where('MovieId', $movieId)
            ->orderBy('StartTime', 'asc');

        // 🔥 Filter theo cinemaId nếu client truyền lên
        if ($cinemaId) {
            $query->whereHas('room', function ($q) use ($cinemaId) {
                $q->where('CinemaId', $cinemaId);
            });
        }

        $showtimes = $query->get();

        return ShowtimeResource::collection($showtimes);
    }
}