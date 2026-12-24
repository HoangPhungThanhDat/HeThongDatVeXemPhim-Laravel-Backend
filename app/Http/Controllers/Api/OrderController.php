<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;

/**
 * @group Orders
 *
 * APIs for managing orders (ticket and food bookings).
 * Orders contain tickets, seats, showtime information, and food & drinks.
 */
class OrderController extends Controller
{
    protected $orderService;

    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;

        // Admin và Staff được tạo đơn
        $this->middleware(['auth:api', 'checkrole:Staff,Admin'])
            ->only(['store', 'counterSale']);

        // Chỉ Admin được cập nhật và xóa đơn
        $this->middleware(['auth:api', 'checkrole:Admin'])
            ->only(['update', 'destroy']);
    }

    /**
     * Get all orders
     *
     * Get a list of all orders. (Admin only)
     *
     * @authenticated
     *
     * @response 200 [
     *   {
     *     "OrderId": 1,
     *     "UserId": 1,
     *     "OrderDate": "2024-01-01 10:00:00",
     *     "TotalAmount": 150000,
     *     "Status": "Paid",
     *     "User": {
     *       "FullName": "Nguyễn Văn A",
     *       "Email": "admin@gauphim.com"
     *     }
     *   }
     * ]
     * @response 401 {
     *   "message": "Unauthenticated"
     * }
     * @response 403 {
     *   "message": "Forbidden - Admin only"
     * }
     */
    public function index()
    {
        return response()->json(['data' => $this->orderService->getAll()]);
    }

    /**
     * Create a new order
     *
     * Create a new order with tickets and food items. (Admin only)
     *
     * @authenticated
     *
     * @bodyParam UserId int required The ID of the user. Example: 1
     * @bodyParam PromotionId int The promotion ID if applied. Example: 1
     * @bodyParam TotalAmount numeric required The total amount. Example: 150000
     * @bodyParam Status string The order status. Enum: Pending, Paid, Cancelled. Example: Paid
     * @bodyParam OrderDate string The order date. Example: 2024-01-01 10:00:00
     *
     * @response 201 {
     *   "OrderId": 1,
     *   "UserId": 1,
     *   "OrderDate": "2024-01-01 10:00:00",
     *   "TotalAmount": 150000,
     *   "Status": "Paid"
     * }
     * @response 422 {
     *   "message": "The given data was invalid.",
     *   "errors": {
     *     "UserId": ["The user id field is required."],
     *     "TotalAmount": ["The total amount field is required."]
     *   }
     * }
     */
    public function store(StoreOrderRequest $request)
    {
        return new OrderResource($this->orderService->create($request->validated()));
    }

    /**
     * Get a specific order
     *
     * Get detailed information about a specific order. (Admin only)
     *
     * @authenticated
     *
     * @urlParam OrderId int required The ID of the order. Example: 1
     *
     * @response 200 {
     *   "OrderId": 1,
     *   "UserId": 1,
     *   "OrderDate": "2024-01-01 10:00:00",
     *   "TotalAmount": 150000,
     *   "Status": "Paid"
     * }
     * @response 404 {
     *   "message": "Order not found"
     * }
     */
    public function show($OrderId)
    {
        return new OrderResource($this->orderService->getById($OrderId));
    }

    /**
     * Update an order
     *
     * Update an existing order. (Admin only)
     *
     * @authenticated
     *
     * @urlParam OrderId int required The ID of the order. Example: 1
     * @bodyParam UserId int The ID of the user. Example: 1
     * @bodyParam TotalAmount numeric The total amount. Example: 150000
     * @bodyParam Status string The order status. Enum: Pending, Paid, Cancelled. Example: Cancelled
     *
     * @response 200 {
     *   "OrderId": 1,
     *   "UserId": 1,
     *   "TotalAmount": 150000,
     *   "Status": "Cancelled"
     * }
     * @response 404 {
     *   "message": "Order not found"
     * }
     */
    public function update(StoreOrderRequest $request, $OrderId)
    {
        return new OrderResource($this->orderService->update($OrderId, $request->validated()));
    }

    /**
     * Delete an order
     *
     * Delete an order from the system. (Admin only)
     *
     * @authenticated
     *
     * @urlParam OrderId int required The ID of the order. Example: 1
     *
     * @response 200 {
     *   "message": "Order deleted successfully"
     * }
     * @response 404 {
     *   "message": "Order not found"
     * }
     */
    public function destroy($OrderId)
    {
        $this->orderService->delete($OrderId);
        return response()->json(['message' => 'Order deleted successfully']);
    }

    /**
     * Get order details with full information
     *
     * Get comprehensive order details including customer info, cinema, room,
     * showtime, tickets, seats, and food & drinks.
     *
     * @authenticated
     *
     * @urlParam OrderId int required The ID of the order. Example: 1
     *
     * @response 200 {
     *   "success": true,
     *   "data": {
     *     "OrderId": 1,
     *     "OrderDate": "2024-01-01 10:00:00",
     *     "TotalAmount": 150000,
     *     "Status": "Paid",
     *     "customer": {
     *       "UserId": 1,
     *       "FullName": "Nguyễn Văn A",
     *       "Email": "admin@gauphim.com",
     *       "PhoneNumber": "0987654321"
     *     },
     *     "tickets": [
     *       {
     *         "TicketId": 1,
     *         "Price": 120000,
     *         "showtime": {
     *           "StartTime": "2024-01-01 10:00:00",
     *           "EndTime": "2024-01-01 13:00:00"
     *         },
     *         "movie": {
     *           "MovieId": 1,
     *           "Title": "Avengers: Endgame"
     *         },
     *         "seat": {
     *           "SeatId": 1,
     *           "Row": "A",
     *           "Number": 1
     *         },
     *         "cinema": {
     *           "CinemaId": 1,
     *           "Name": "CGV Vincom Center"
     *         }
     *       }
     *     ],
     *     "food_and_drinks": [
     *       {
     *         "ItemId": 1,
     *         "Name": "Bắp rang bơ",
     *         "Price": 30000,
     *         "Quantity": 1,
     *         "TotalPrice": 30000
     *       }
     *     ],
     *     "summary": {
     *       "sub_total": 150000,
     *       "discount": 0,
     *       "final_total": 150000,
     *       "total_tickets": 1,
     *       "total_food_items": 1
     *     }
     *   }
     * }
     * @response 404 {
     *   "success": false,
     *   "message": "Không tìm thấy đơn hàng"
     * }
     */
    public function getOrderDetails($OrderId)
    {
        $data = $this->orderService->getOrderDetails($OrderId);
        if (!$data) return response()->json(['success' => false, 'message' => 'Không tìm thấy đơn hàng'], 404);
        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Get current user's orders
     *
     * Get all orders of the authenticated user.
     *
     * @authenticated
     *
     * @response 200 {
     *   "success": true,
     *   "data": [
     *     {
     *       "OrderId": 1,
     *       "OrderDate": "2024-01-01 10:00:00",
     *       "TotalAmount": 150000,
     *       "Status": "Paid",
     *       "customer": {
     *         "FullName": "Nguyễn Văn A"
     *       },
     *       "total_tickets": 2,
     *       "total_food_items": 1
     *     }
     *   ]
     * }
     * @response 401 {
     *   "success": false,
     *   "message": "Vui lòng đăng nhập"
     * }
     */
    public function getMyOrders()
    {
        $user = auth()->user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Vui lòng đăng nhập'], 401);
        $result = $this->orderService->getMyOrders($user->UserId);
        return response()->json(['success' => true, 'data' => $result['data'], 'pagination' => $result['pagination']]);
    }

    /**
     * Get current user's order details
     *
     * Get detailed information of a specific order belonging to the authenticated user.
     *
     * @authenticated
     *
     * @urlParam OrderId int required The ID of the order. Example: 1
     *
     * @response 200 {
     *   "success": true,
     *   "data": { ... full order details ... }
     * }
     * @response 401 {
     *   "success": false,
     *   "message": "Vui lòng đăng nhập"
     * }
     * @response 404 {
     *   "success": false,
     *   "message": "Không tìm thấy đơn hàng"
     * }
     */
    public function getMyOrderDetails($OrderId)
    {
        $user = auth()->user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Vui lòng đăng nhập'], 401);
        if (!$this->orderService->checkOrderOwnership($OrderId, $user->UserId)) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy đơn hàng'], 404);
        }
        return $this->getOrderDetails($OrderId);
    }

    /**
     * Get orders by user ID
     *
     * Get all orders of a specific user. (Admin only)
     *
     * @authenticated
     *
     * @urlParam UserId int required The ID of the user. Example: 1
     *
     * @response 200 {
     *   "success": true,
     *   "data": [...]
     * }
     * @response 404 {
     *   "success": false,
     *   "message": "Không tìm thấy đơn hàng"
     * }
     */
    public function getUserOrders($UserId)
    {
        $result = $this->orderService->getUserOrders($UserId);
        if ($result === null) return response()->json(['success' => false, 'message' => 'Không tìm thấy đơn hàng'], 404);
        return response()->json(['success' => true, 'data' => $result]);
    }

    /**
     * Bán vé tại quầy
     *
     * Staff và Admin được phép thực hiện.
     * Tạo đơn hàng gồm vé + combo, ghi nhận thanh toán, cập nhật trạng thái ghế.
     *
     * @authenticated
     *
     * @bodyParam ShowtimeId int required ID suất chiếu. Example: 1
     * @bodyParam SeatIds int[] required Danh sách SeatId. Example: [5, 6, 7]
     * @bodyParam UserId int ID khách hàng (nếu có). Example: 10
     * @bodyParam Combos object[] Danh sách combo. Example: [{"ItemId": 1, "Quantity": 2}]
     * @bodyParam Combos[].ItemId int required ID combo. Example: 1
     * @bodyParam Combos[].Quantity int required Số lượng. Example: 2
     * @bodyParam PaymentMethod string required Enum: Cash, CreditCard, Momo, ZaloPay. Example: Cash
     *
     * @response 201 {
     *   "success": true,
     *   "message": "Bán vé tại quầy thành công.",
     *   "data": {
     *     "OrderId": 1,
     *     "TotalAmount": 150000,
     *     "SubTotal": 138000,
     *     "VAT": 12000,
     *     "PaymentMethod": "Cash",
     *     "tickets": [
     *       {"TicketId": 1, "SeatId": 5, "SeatName": "A1"}
     *     ]
     *   }
     * }
     * @response 401 {
     *   "success": false,
     *   "message": "Vui lòng đăng nhập lại."
     * }
     * @response 422 {
     *   "message": "The given data was invalid.",
     *   "errors": {
     *     "SeatIds": ["Ghế A1 không còn trống."]
     *   }
     * }
     * @response 500 {
     *   "success": false,
     *   "message": "Không thể tạo đơn hàng tại quầy."
     * }
     */
    public function counterSale(Request $request)
    {
        $validated = $request->validate([
            'ShowtimeId' => ['required', 'integer', 'exists:showtimes,ShowtimeId'],
            'SeatIds' => ['required', 'array', 'min:1'],
            'SeatIds.*' => ['required', 'integer', 'distinct', 'exists:seats,SeatId'],
            'UserId' => ['nullable', 'integer', 'exists:users,UserId'],
            'Combos' => ['nullable', 'array'],
            'Combos.*.ItemId' => ['required', 'integer', 'exists:foodanddrinks,ItemId'],
            'Combos.*.Quantity' => ['required', 'integer', 'min:1'],
            'PaymentMethod' => ['required', 'in:Cash,CreditCard,Momo,ZaloPay'],
        ]);

        $staff = Auth::user();
        if (!$staff) return response()->json(['success' => false, 'message' => 'Vui lòng đăng nhập lại.'], 401);

        try {
            $result = $this->orderService->counterSale($validated, $staff->UserId);
            return response()->json(['success' => true, 'message' => 'Bán vé tại quầy thành công.', 'data' => $result], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('COUNTER SALE ERROR', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'message' => 'Không thể tạo đơn hàng tại quầy.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * In vé
     *
     * Trả về view HTML để in vé.
     *
     * @authenticated
     *
     * @urlParam OrderId int required The ID of the order. Example: 1
     *
     * @response 200 HTML view
     */
    public function printTicket($OrderId)
    {
        $order = Order::with([
            'orderDetails.ticket.showtime.movie',
            'orderDetails.ticket.showtime.room.cinema',
            'orderDetails.ticket.seat',
            'user'
        ])->findOrFail($OrderId);

        return view('tickets.print', compact('order'));
    }

    /**
     * Xuất danh sách đơn hàng ra file CSV
     *
     * @authenticated
     *
     * @response 200 CSV file
     */
    public function exportExcel()
    {
        $orders = Order::with([
            'user', 'payments',
            'orderDetails.ticket.showtime.movie',
            'orderDetails.ticket.showtime.room.cinema',
            'orderDetails.ticket.seat'
        ])->orderByDesc('OrderDate')->get();

        $filename = 'danh-sach-don-hang-' . date('Y-m-d') . '.csv';
        $handle = fopen('php://output', 'w');
        fputs($handle, "\xEF\xBB\xBF");

        fputcsv($handle, ['Mã Đơn', 'Khách Hàng', 'Phim', 'Rạp', 'Phòng', 'Ghế', 'Tổng Tiền', 'Trạng Thái', 'Ngày Đặt']);

        foreach ($orders as $order) {
            $details = $order->orderDetails;
            $firstTicket = $details->whereNotNull('TicketId')->first();
            $movie = $firstTicket->ticket->showtime->movie->Title ?? '';
            $cinema = $firstTicket->ticket->showtime->room->cinema->Name ?? '';
            $room = $firstTicket->ticket->showtime->room->Name ?? '';
            $seats = $details->map(fn($d) => $d->ticket->seat ? ($d->ticket->seat->Row . $d->ticket->seat->Number) : null)->filter()->implode(', ');

            fputcsv($handle, [
                $order->OrderId,
                $order->user->FullName ?? 'Khách lẻ',
                $movie, $cinema, $room, $seats,
                $order->TotalAmount,
                $order->Status === 'Paid' ? 'Đã thanh toán' : $order->Status,
                $order->OrderDate
            ]);
        }

        fclose($handle);

        return response()->streamDownload(function () use ($handle) {}, $filename, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}