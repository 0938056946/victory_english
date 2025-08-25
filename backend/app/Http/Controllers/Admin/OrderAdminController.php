<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use Carbon\Carbon;

class OrderAdminController extends Controller
{
    // ✅ API: GET /api/admin/orders
    public function index(Request $request)
    {
        $query = Order::with(['user', 'course']);
//lọc trạng thái đơn hàng
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhereHas('user', function ($q2) use ($search) {
                        $q2->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('course', function ($q3) use ($search) {
                        $q3->where('title', 'like', '%' . $search . '%');
                    });
            });
        }

        $orders = $query->orderByDesc('created_at')->get();

        $orders->transform(function ($order) {
            $course = $order->course;

            // Gộp đầy đủ thông tin course vào biến dùng lại
            $courseData = $course ? [
                'id' => $course->id,
                'title' => $course->title,
                'type' => $course->type,
                'price' => $course->price,
                'sale_price' => $course->sale_price,
                'sale_start' => $course->sale_start ? Carbon::parse($course->sale_start)->toIso8601String() : null,
                'sale_end' => $course->sale_end ? Carbon::parse($course->sale_end)->toIso8601String() : null,
            ] : [
                'id' => null,
                'title' => '❌ Không tìm thấy',
                'type' => 'online',
                'price' => null,
                'sale_price' => null,
                'sale_start' => null,
                'sale_end' => null,
            ];

            // Tính giá trị amount thực tế
            $now = now();
            $amount = $order->amount;

// hiển thị đơn hnagf đầy đủ
            return [
                'id' => $order->id,
                'user_id' => $order->user_id,
                'user' => $order->user,
                'course_id' => $order->course_id,
                'course' => $courseData, // ✅ đây là chỗ bạn muốn
                'amount' => $amount,
                'vnpay_payment_status' => $order->vnpay_payment_status,
                'status' => $order->status,
                'created_at' => optional($order->created_at)->toIso8601String(),
                'updated_at' => optional($order->updated_at)->toIso8601String(),
            ];
        });



        return response()->json(['orders' => $orders]);
    }



}
