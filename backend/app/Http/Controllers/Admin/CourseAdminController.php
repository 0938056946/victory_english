<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CourseAdminController extends Controller
{
    /**
     * lấy danh sách các khóa học Hiển thị danh sách khóa học (dành cho admin hoặc course_manager).
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role, ['admin', 'course_manager'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $today = now()->toDateString(); // chỉ lấy ngày (YYYY-MM-DD)
        //truy vấn không lấy hết select*
        $courses = Course::select([
            'id',
            'title',
            'description',         // ✅ thêm dòng này
            'course_details',      // ✅ thêm dòng này
            'purpose',
            'target_score',
            'price',
            'sale_price',
            'sale_start',
            'sale_end',
            'duration',
            'status',
            'video_url',
            'level',
            'category_id',
            'slug'
        ])
            //lấy thêm thông tin của category chỉ lấy id và name 
            ->with('category:id,name')
            ->orderBy('id', 'desc') //giảm dần
            ->get()
            //xem có đang giảm giá không, duyệt từng khóa học trong danh sách và xử lý logic liên quan đến giá
            ->map(function ($course) use ($today) {
                $price = (float) $course->price;
                $salePrice = $course->sale_price ? (float) $course->sale_price : null;
                //Đưa sale_start, sale_end về định dạng ngày (Y-m-d) để dễ so sánh với $today, 
                $saleStart = $course->sale_start ? Carbon::parse($course->sale_start)->toDateString() : null;
                $saleEnd = $course->sale_end ? Carbon::parse($course->sale_end)->toDateString() : null;
                //khỏi tại các biến logic
                $isOnSale = false;
                $discountPercent = 0;
                $finalPrice = $price;
                $daysUntilSaleStart = null;
                $daysUntilSaleEnd = null;

                if ($salePrice !== null && $saleStart && $saleEnd) {
                    if ($today < $saleStart) {
                        // Chưa đến ngày giảm giá, tính ngày còn lại đến bắt đầu giảm giá
                        $daysUntilSaleStart = Carbon::parse($today)->diffInDays($saleStart);
                    } elseif ($today >= $saleStart && $today <= $saleEnd && $salePrice < $price) {
                        // Đang trong thời gian khuyến mãi
                        $isOnSale = true;
                        $finalPrice = $salePrice;
                        $discountPercent = round(100 - ($salePrice / $price * 100));
                        //tính số ngày còn lại đêns khi kết thúc giảm giá, tính số ngày chên lệch
                        $daysUntilSaleEnd = Carbon::parse($today)->diffInDays($saleEnd);
                    }
                }

                return [
                    ...$course->toArray(),
                    'is_on_sale' => $isOnSale,
                    'final_price' => number_format($finalPrice, 2, '.', ''),
                    'discount_percent' => $discountPercent,
                    'days_until_sale_start' => $daysUntilSaleStart,
                    'days_until_sale_end' => $daysUntilSaleEnd,
                ];
            });

        return response()->json($courses);
    }

    /**
     * Thêm mới một khóa học.
     */
    public function store(Request $request)
    {

        try {
            // ✅ Bước 1: Validate dữ liệu đầu vào
            $validated = $request->validate([
                'title'           => 'required|string|max:255',
                'description'     => 'nullable|string',
                'category_id'     => 'required|exists:categories,id',
                'level'           => 'required|in:beginner,intermediate,advanced',
                'price'           => 'required|numeric',
                'duration'        => 'required|integer',
                'status'          => 'required|in:active,inactive,coming_soon',
                'video_url'       => 'nullable|url',
                'course_details'  => 'nullable|string',
                'target_score'    => 'nullable|numeric|min:0|max:1000',
                'purpose'         => 'nullable|array', // Chấp nhận mảng thay vì chuỗi

            ]);

            // ✅ Bước 2: Lấy slug từ category
            $category = Category::findOrFail($validated['category_id']);
            $slug = strtolower(trim($category->slug));

            // ✅ Debug: Kiểm tra slug có hợp lệ không
            Log::info('🎯 Slug lấy từ category:', ['slug' => $slug]);

            // ✅ Bước 3: Chặn slug sai giá trị ENUM (nếu có)
            if (!in_array($slug, ['ielts', 'toeic'])) {
                return response()->json([
                    'message' => "Slug '$slug' không hợp lệ. Chỉ chấp nhận 'ielts' hoặc 'toeic'."
                ], 422);
            }

            $validated['slug'] = $slug;



            // ✅ Bước 5: Mã hóa purpose nếu là mảng
            if (is_array($validated['purpose'])) {
                $validated['purpose'] = json_encode($validated['purpose']);
            }

            // ✅ Debug cuối trước khi insert
            Log::info('📥 Dữ liệu sắp ghi vào bảng courses:', $validated);

            // ✅ Bước 6: Tạo khóa học
            $course = Course::create($validated);

            return response()->json($course, 201);
        } catch (\Exception $e) {
            // ❌ Nếu có lỗi, log ra chi tiết để debug
            Log::error('❌ Lỗi khi thêm khóa học:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Đã xảy ra lỗi khi thêm khóa học',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    /**
     * Lấy thông tin chi tiết một khóa học.
     */
    public function show($id)
    {
        $course = Course::with('category:id,name')->findOrFail($id);
        return response()->json($course);
    }

    /**
     * Cập nhật thông tin một khóa học.
     */
    public function update(Request $request, $id)
    {
        $course = Course::findOrFail($id);

        $validated = $request->validate([
            'title'           => 'required|string|max:255',
            'description'     => 'nullable|string',
            'category_id'     => 'required|exists:categories,id',
            'level'           => 'required|in:beginner,intermediate,advanced',
            'price'           => 'required|numeric',
            'duration'        => 'required|integer',
            'status'          => 'required|in:active,inactive,coming_soon',
            'video_url'       => 'nullable|url',
            'course_details'  => 'nullable|string',
            'target_score'    => 'nullable|numeric|min:0|max:1000',
            'purpose'         => 'nullable|array',


        ]);
        $category = Category::findOrFail($validated['category_id']);
        $slug = strtolower(trim($category->slug));

        // ✅ Debug: Kiểm tra slug có hợp lệ không
        Log::info('🎯 Slug lấy từ category:', ['slug' => $slug]);

        // ✅ Bước 3: Chặn slug sai giá trị ENUM (nếu có)
        if (!in_array($slug, ['ielts', 'toeic'])) {
            return response()->json([
                'message' => "Slug '$slug' không hợp lệ. Chỉ chấp nhận 'ielts' hoặc 'toeic'."
            ], 422);
        }

        $validated['slug'] = $slug;
        // ✅ Cập nhật người sửa đổi


        // ✅ Encode 'purpose' nếu là mảng
        if (is_array($validated['purpose'])) {
            $validated['purpose'] = json_encode($validated['purpose']);
        }

        $course->update($validated);

        return response()->json($course);
    }

    /**
     * Xóa một khóa học.
     */
    public function destroy($id)
    {
        // ✅ Kiểm tra xem khoá học có tồn tại không
        $course = Course::find($id);
        if (!$course) {
            return response()->json(['message' => 'Không tìm thấy khoá học.'], 404);
        }

        // ✅ Kiểm tra có học viên nào đã mua khoá học hay chưa
        $hasOrders = DB::table('orders')
            ->where('course_id', $id)
            ->where('status', 'completed')
            ->where('vnpay_payment_status', 'completed')
            ->exists();

        if ($hasOrders) {
            Log::warning("⛔ Huỷ bỏ xoá khoá học ID {$id} vì đã có người sở hữu.");
            return response()->json([
                'message' => '⛔ Không thể xoá vì đã có học viên sở hữu khoá học này.'
            ], 403);
        }

        // ✅ Nếu không có ai sở hữu → xoá các liên kết bài học trước
        DB::table('course_lesson_links')->where('course_id', $id)->delete();

        // ✅ Sau đó mới xoá khoá học
        $course->delete();

        Log::info("✅ Đã xoá thành công khoá học ID {$id}.");
        return response()->json(['message' => '✅ Đã xoá khoá học thành công.']);
    }
    //thêm chương trình giảm giá cho nhiều khóa học
    public function applyDiscount(Request $request)
    {
        $validated = $request->validate([
            'course_ids'        => 'required|array|min:1',
            'course_ids.*'      => 'exists:courses,id',
            'discount_percent'  => 'required|numeric|min:1|max:99',
            'sale_start' => 'required|date|after_or_equal:today',
            'sale_end'          => 'required|date|after_or_equal:sale_start',
        ]);

        $updatedCourses = [];
        //duyệt từng cource, lặp quatừng id được gửi lên từ fontend
        foreach ($validated['course_ids'] as $courseId) {
            $course = Course::find($courseId);

            if (!$course) continue;

            $originalPrice = (float) $course->price;
            $discount = $validated['discount_percent'];
            //r
            $salePrice = round($originalPrice * (100 - $discount) / 100, 2);

            $course->update([
                'sale_price' => $salePrice,
                'sale_start' => $validated['sale_start'],
                'sale_end'   => $validated['sale_end'],
            ]);

            $updatedCourses[] = [
                'id' => $course->id,
                'title' => $course->title,
                'original_price' => $originalPrice,
                'sale_price' => $salePrice,
                'discount_percent' => $discount,
                'sale_start' => $course->sale_start,
                'sale_end' => $course->sale_end,
            ];
        }

        return response()->json([
            'message' => 'Cập nhật giá khuyến mãi thành công cho ' . count($updatedCourses) . ' khóa học.',
            'data' => $updatedCourses
        ]);
    }

    public function updateDiscount(Request $request)
    {
        $validated = $request->validate([
            'course_ids'        => 'required|array|min:1',
            'course_ids.*'      => 'exists:courses,id',
            'discount_percent'  => 'required|numeric|min:1|max:99',
            'sale_start' =>         'required|date|after_or_equal:today', //now//yesterday
            'sale_end'          => 'required|date|after_or_equal:sale_start',
        ]);

        $updatedCourses = [];

        foreach ($validated['course_ids'] as $courseId) {
            $course = Course::find($courseId);
            if (!$course) continue;

            $originalPrice = (float) $course->price;
            $discount = $validated['discount_percent'];
            $salePrice = round($originalPrice * (100 - $discount) / 100, 2);

            $course->update([
                'sale_price' => $salePrice,
                'sale_start' => $validated['sale_start'],
                'sale_end'   => $validated['sale_end'],
            ]);

            $updatedCourses[] = [
                'id' => $course->id,
                'title' => $course->title,
                'sale_price' => $salePrice,
                'sale_start' => $course->sale_start,
                'sale_end' => $course->sale_end,
            ];
        }

        return response()->json([
            'message' => '✅ Đã cập nhật lại khuyến mãi.',
            'data' => $updatedCourses
        ]);
    }
    public function removeDiscount(Request $request)
    {
        $validated = $request->validate([
            'course_ids' => 'required|array|min:1',
            'course_ids.*' => 'exists:courses,id',
        ]);

        $removed = [];

        foreach ($validated['course_ids'] as $courseId) {
            $course = Course::find($courseId);
            if (!$course) continue;

            $course->update([
                'sale_price' => null,
                'sale_start' => null,
                'sale_end' => null,
            ]);

            $removed[] = [
                'id' => $course->id,
                'title' => $course->title,
            ];
        }

        return response()->json([
            'message' => '🗑️ Đã gỡ khuyến mãi khỏi ' . count($removed) . ' khóa học.',
            'data' => $removed
        ]);
    }
}
