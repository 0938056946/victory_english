<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class OrderController extends Controller
{
    // ✅ Tạo đơn hàng (chỉ hỗ trợ thanh toán VNPAY)
    public function createOrder(Request $request)
    {
        $user = Auth::user();
    
        if (!$user) {
            return response()->json(['message' => 'Bạn cần đăng nhập'], 401);
        }
    
        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'payment_method' => 'required|string|in:vnpay',
        ]);
    
        $course = Course::findOrFail($validated['course_id']);
        $now = now();
    
        $finalPrice = $course->price;
        $discountPercent = null;
        $discountStart = null;
        $discountEnd = null;
        $discountPrice = null;
    
        if (
            $course->sale_price &&
            $course->sale_start &&
            $course->sale_end &&
            $now->between(Carbon::parse($course->sale_start)->startOfDay(), Carbon::parse($course->sale_end)->endOfDay()) &&
            $course->sale_price < $course->price
        ) {
            $finalPrice = $course->sale_price;
            $discountPrice = $course->sale_price;
            $discountPercent = round(100 - ($course->sale_price / $course->price * 100));
            $discountStart = $course->sale_start;
            $discountEnd = $course->sale_end;
        }
    
        // ❌ Đã mua rồi
        $exists = Order::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->where('status', 'completed')
            ->exists();
    
        if ($exists) {
            return response()->json(['message' => 'Bạn đã mua khóa học này rồi'], 409);
        }
    
        // ❌ Đơn chưa thanh toán đã tồn tại
        $pending = Order::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->where('status', 'pending')
            ->first();
    
        if ($pending) {
            $redirectUrl = $this->generateVnpayUrl($pending);
            return response()->json([
                'redirect_url' => $redirectUrl,
                'message' => 'Tiếp tục thanh toán đơn hàng trước đó',
            ]);
        }
    
        // ✅ Tạo đơn mới
        $code_cart = rand(100000, 999999);
    
        $order = Order::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'amount' => $finalPrice,
            'payment_method' => 'vnpay',
            'vnp_txn_ref' => $code_cart,
            'vnpay_payment_status' => 'pending',
            'status' => 'pending',
    
            // 🔽 Ghi lại snapshot giảm giá
            'original_price' => $course->price,
            'discount_price' => $discountPrice,
            'discount_percent' => $discountPercent,
            'discount_start' => $discountStart,
            'discount_end' => $discountEnd,
        ]);
    
        $redirectUrl = $this->generateVnpayUrl($order);
    
        return response()->json([
            'redirect_url' => $redirectUrl,
            'message' => 'Tạo đơn hàng thành công',
        ]);
    }
    

    // ✅ Tạo link thanh toán VNPAY
    private function generateVnpayUrl(Order $order)
    {
        $vnp_Url = "https://sandbox.vnpayment.vn/paymentv2/vpcpay.html";
        $vnp_Returnurl = "http://127.0.0.1:3000/payment-success";
        $vnp_TmnCode = "GTJ9MG49";
        $vnp_HashSecret = "1M0NX7ONI79GRZ1BAGYATTOSZR6M107U";

        $inputData = [
            "vnp_Version" => "2.1.0",
            "vnp_TmnCode" => $vnp_TmnCode,
            "vnp_Amount" => $order->amount * 100,
            "vnp_Command" => "pay",
            "vnp_CreateDate" => date('YmdHis'),
            "vnp_CurrCode" => "VND",
            "vnp_IpAddr" => request()->ip(),
            "vnp_Locale" => "vn",
            "vnp_OrderInfo" => "Thanh toán đơn hàng #" . $order->id,
            "vnp_OrderType" => "billpayment",
            "vnp_ReturnUrl" => $vnp_Returnurl,
            "vnp_TxnRef" => $order->vnp_txn_ref,
        ];

        ksort($inputData);

        $hashdata = '';
        $query = '';
        $i = 0;
        foreach ($inputData as $key => $value) {
            $hashdata .= ($i++ ? '&' : '') . urlencode($key) . "=" . urlencode($value);
            $query .= urlencode($key) . "=" . urlencode($value) . '&';
        }

        $vnpSecureHash = hash_hmac('sha512', $hashdata, $vnp_HashSecret);
        $vnp_Url .= '?' . $query . 'vnp_SecureHash=' . $vnpSecureHash;

        return $vnp_Url;
    }

    // ✅ Xác nhận thanh toán từ frontend
    public function vnpayReturn(Request $request)
    {
        $vnp_TxnRef = $request->input('vnp_TxnRef');
        $vnp_ResponseCode = $request->input('vnp_ResponseCode');

        $order = Order::where('vnp_txn_ref', $vnp_TxnRef)->first();

        if (!$order) {
            return response()->json(['message' => 'Không tìm thấy đơn hàng'], 404);
        }

        if ($vnp_ResponseCode === '00') {
            // ✅ Xoá đơn pending khác
            Order::where('user_id', $order->user_id)
                ->where('course_id', $order->course_id)
                ->where('status', 'pending')
                ->where('id', '!=', $order->id)
                ->delete();

            // ✅ Cập nhật đơn hiện tại
            $order->update([
                'status' => 'completed',
                'vnpay_payment_status' => 'completed',
            ]);

            \App\Models\UserCourseProgress::updateOrCreate(
                [
                    'user_id' => $order->user_id,
                    'course_id' => $order->course_id,
                ],
                [
                    'status' => 'not_started',
                    'started_at' => now(),
                    'created_at' => now(),
                ]
            );

            return response()->json(['message' => 'Thanh toán thành công']);
        } else {
            $order->update([
                'status' => 'failed',
                'vnpay_payment_status' => 'failed',
            ]);

            return response()->json(['message' => 'Thanh toán thất bại']);
        }
    }

    // ✅ Lấy danh sách đơn của người dùng
    public function getMyOrders(Request $request)
{
    $orders = \App\Models\Order::with('course')
        ->where('user_id', $request->user()->id)
        ->get()
        ->map(function ($order) {
            $user = $order->user;
            $discountAmount = $order->original_price && $order->discount_percent
                ? round($order->original_price * ($order->discount_percent / 100))
                : 0;

            return [
                'id' => $order->id,
                'course_id' => $order->course_id,
                'course_title' => optional($order->course)->title,
                'amount' => $order->amount,
                'original_price' => $order->original_price,
                'discount_percent' => $order->discount_percent,
                'discount_amount' => $discountAmount,
                'payment_method' => $order->payment_method,
                'vnpay_payment_status' => $order->vnpay_payment_status,
                'status' => $order->status,
                'created_at' => $order->created_at->format('H:i d/m/Y'),
                'user_info' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'gender' => $user->gender,
                ]
            ];
        });

    return response()->json($orders);
}


    public function destroy($id)
    {
        $order = Order::findOrFail($id);

        if ($order->user_id !== Auth::id()) {
            return response()->json(['message' => 'Không có quyền'], 403);
        }

        // Không cho xoá đơn đã hoàn thành (đã thanh toán)
        if ($order->status === 'completed') {
            return response()->json(['message' => 'Đơn hàng đã thanh toán, không thể xoá!'], 400);
        }

        $order->delete();

        return response()->json(['message' => 'Xoá thành công']);
    }
}
