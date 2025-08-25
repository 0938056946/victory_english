<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class DashboardController extends Controller
{
    public function data(Request $request)
    {
        if (!in_array($request->user()->role, ['admin', 'order_manager'])) {
            //trả về phản hồi
            return response()->json(['message' => 'Unauthorized'], 403);
        }
//lấy giá trị from được gửi lên từ url hoặc from
        $from = $request->input('from') ?? Carbon::now()->subDays(30)->toDateString();//chuyển sang định dạng chuỗi ngày
        $to = $request->input('to') ?? Carbon::today()->toDateString();
        $today = Carbon::today();
//tổng đơn hàng hômnay đếm tổng số đơn hàng được tạo ra trong ngày hiện tại
        $todayOrders = DB::table('orders')
            ->whereDate('created_at', $today)
            ->count();
//tính tổng tiền doanh thu hôm nay từ các đơn hàng đã hoàn thành trong ngày hiện tại
        $todayRevenue = DB::table('orders')
            ->whereDate('created_at', $today)
            ->where('status', 'completed')
            ->sum('amount');
// tổng số khóa học
        $totalCourses = DB::table('courses')->count();

        // Giao dịch hoàn thành
        $rawSuccess = DB::table('orders')
        //chỉ lấy ngày , tổng tiền của đơn hàng đó gọi là revenue
            ->selectRaw("DATE(created_at) as date, SUM(amount) as revenue")
            ->where('status', 'completed')
            //lọc các đơn hàng có thời gian từ font đến to
            ->whereBetween('created_at', [$from, $to])
            ->groupByRaw("DATE(created_at)")

            ->orderBy('date', 'ASC')
//lấy tất cả dữ iệu
            ->get();

        $mapSuccess = $rawSuccess->keyBy('date');
        //CarbonPeriod là một tiện ích của thư viện Carbon trong Laravel/PHP dùng để tạo ra một dãy ngày liên tiếp trong một khoảng thời gian xác định.
        $range = CarbonPeriod::create($from, $to);


        $chartSuccessRevenue = collect($range)->map(function ($date) use ($mapSuccess) {
            $dateStr = $date->toDateString();
            return [
                'date' => $dateStr,
                'revenue' => (int) ($mapSuccess[$dateStr]->revenue ?? 0)
            ];
        });
//kết quả sẽ trả về json api
        return response()->json([
            'todayOrders' => $todayOrders,
            'todayRevenue' => $todayRevenue,
            'totalCourses' => $totalCourses,
            'chartSuccessRevenue' => $chartSuccessRevenue,
        ]);
    }
//theo tháng
    public function revenueByDate(Request $request)
    {
        if (!in_array($request->user()->role, ['admin', 'order_manager'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        $month = $request->input('month');
        $from = $request->input('from');
        $to = $request->input('to');
        if ($month) {
            [$y, $m] = explode('-', $month);
            $revenue = DB::table('orders')
                ->where('status', 'completed')
                ->whereYear('created_at', $y)
                ->whereMonth('created_at', $m)
                ->sum('amount');

            return response()->json([
                'type' => 'month',
                'target' => $month,
                'revenue' => $revenue,
            ]);
        }


// xử lý khi người dùng chọn ngày tháng cụ thể
        if ($from && $to) {
            $rawSuccess = DB::table('orders')
                ->selectRaw("DATE(created_at) as date, SUM(amount) as revenue")
                ->where('status', 'completed')
                ->whereBetween('created_at', [
                    Carbon::parse($from)->startOfDay(),
                    Carbon::parse($to)->endOfDay()
                ])
                
                ->groupByRaw("DATE(created_at)")
                ->orderBy('date', 'ASC')
                ->get();

            $mapSuccess = $rawSuccess->keyBy('date');
            $range = CarbonPeriod::create($from, $to);


            $chart = collect($range)->map(function ($date) use ($mapSuccess) {
                $dateStr = $date->toDateString();
                return [
                    'date' => $dateStr,
                    'revenue' => (int) ($mapSuccess[$dateStr]->revenue ?? 0)
                ];
            });

            return response()->json([
                'type' => 'range',
                'from' => $from,
                'to' => $to,
                'chart' => $chart,
                 
            ]);
        }

        return response()->json(['message' => 'Vui lòng cung cấp date, month, year hoặc from/to.'], 400);
    }

    public function ordersByDate(Request $request)
    {
        if (!in_array($request->user()->role, ['admin', 'order_manager'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
    
        $date = $request->input('date');
        if (!$date) {
            return response()->json(['message' => 'Thiếu ngày'], 400);
        }
    
        try {
            $rawOrders = DB::table('orders')
                ->join('users', 'orders.user_id', '=', 'users.id')
                ->join('courses', 'orders.course_id', '=', 'courses.id')
                //lọc các đơn hàng
                ->whereDate('orders.created_at', $date)
                ->where('orders.status', 'completed')
                //lấy các trường cần thiết 
                ->select(
                    'orders.id',
                    'orders.amount',
                    'orders.status',
                    'orders.created_at as ordered_at',
                    'courses.title as course',
                    'courses.price as original_price',
                    'courses.sale_price',
                    'courses.sale_start',
                    'courses.sale_end',
                    'users.name as buyer'
                )
                ->orderBy('orders.created_at', 'asc')
                ->get();//truy vấn
    
            // Kiểm tra xem đơn hàng có nằm trong khoảng sale không
            $orders = $rawOrders->map(function ($order) {
                $orderedAt = \Carbon\Carbon::parse($order->ordered_at);
                $saleStart = $order->sale_start ? \Carbon\Carbon::parse($order->sale_start) : null;
                $saleEnd = $order->sale_end ? \Carbon\Carbon::parse($order->sale_end) : null;
    
                // Nếu đơn được mua TRƯỚC khi sale bắt đầu hoặc ngoài khoảng sale
                $isInSale = $saleStart && $saleEnd && $orderedAt->between($saleStart, $saleEnd);
    
                return [
                    'id' => $order->id,
                    'buyer' => $order->buyer,
                    'course' => $order->course,
                    'original_price' => $order->original_price,
                    'sale_price' => $isInSale ? $order->sale_price : null,
                    'sale_start' => $isInSale ? $order->sale_start : null,
                    'sale_end' => $isInSale ? $order->sale_end : null,
                    'amount' => $order->amount,
                    'status' => $order->status,
                    'created_at' => $order->ordered_at,
                ];
            });
    
            return response()->json($orders);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Lỗi khi truy vấn đơn hàng',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
}
//Đây là chức năng quan trọng nhằm giúp người quản trị dễ dàng kiểm soát đơn hàng, doanh thu, và hiệu suất hoạt động của hệ thống.

// 🧩 Nội dung hiển thị và nghiệp vụ xử lý
// ✅ Thống kê nhanh (Số liệu tổng hợp trong ngày)

// Đơn hàng hôm nay: Đếm tổng số đơn hàng được tạo ra trong ngày hiện tại.

// Doanh thu hôm nay: Tính tổng số tiền thu được từ các đơn hàng đã hoàn tất trong ngày.

// Tổng số khóa học: Hiển thị tổng số khóa học đang có trên hệ thống.

// Doanh thu theo tháng: Cho phép chọn tháng và hiển thị tổng doanh thu từ các đơn đã hoàn tất trong tháng đó.

// 📆 Lọc đơn hàng theo ngày cụ thể

// Admin chọn 1 ngày bất kỳ → hệ thống trả về danh sách đơn hàng đã thanh toán trong ngày đó, bao gồm thông tin:

// Người mua, tên khóa học, giá gốc, giá khuyến mãi, thời gian khuyến mãi, số tiền đã thanh toán, trạng thái.

// Nếu đơn hàng rơi vào khoảng thời gian có khuyến mãi, hệ thống sẽ tự động hiển thị giá khuyến mãi kèm thời gian sale.

// 📊 Biểu đồ doanh thu theo thời gian

// Admin chọn khoảng ngày (from – to), hệ thống sẽ vẽ biểu đồ 2 tuyến:

// Tổng doanh thu: Tổng tất cả các đơn (không phân biệt trạng thái).

// Doanh thu thành công: Chỉ tính các đơn hàng ở trạng thái completed.

// Dữ liệu biểu đồ giúp quản trị viên dễ dàng đánh giá xu hướng doanh thu, phát hiện sớm thời điểm giảm sút hoặc tăng trưởng bất thường.

// ⚙️ Các xử lý nghiệp vụ chính trong backend
// Xác thực phân quyền: Chỉ những tài khoản có vai trò admin hoặc order_manager mới truy cập được dashboard.

// Tự động sinh dữ liệu theo thời gian: Mặc định hiển thị dữ liệu 30 ngày gần nhất nếu không chọn cụ thể.

// Phân loại biểu đồ rõ ràng:

// Tách riêng giữa giao dịch tổng và giao dịch thành công để phản ánh thực tế doanh thu.

// Tính toán tự động khuyến mãi: Dựa vào thời điểm đặt đơn so với khoảng thời gian khuyến mãi của từng khóa học.

