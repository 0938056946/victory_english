<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\DB;


class UserController extends Controller
{
    // ✅ Trả về thông tin người dùng đang đăng nhập
    public function me()
    {
        $user = Auth::guard('sanctum')->user();

        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Tổng số bài tập đã làm
        $totalCompletedExercises = DB::table('user_exercise_results')
            ->where('user_id', $user->id)
            ->where('status', 'good')
            ->count();

        // Tiến độ các khóa học
        $courseProgress = DB::table('user_course_progress')
            ->join('courses', 'courses.id', '=', 'user_course_progress.course_id')
            ->select(
                'courses.id as course_id',
                'courses.title as course_title',
                'user_course_progress.completed_exercise',
                'user_course_progress.total_exercise',
                DB::raw('ROUND((user_course_progress.completed_exercise / user_course_progress.total_exercise) * 100, 2) as progress_percent')
            )
            ->where('user_course_progress.user_id', $user->id)
            ->get();

        // Số lượng khóa học đã mua (đơn hàng thành công)
        $purchasedCoursesCount = DB::table('orders')
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->distinct('course_id')
            ->count('course_id');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'gender' => $user->gender,
            'address' => $user->address,
            'avatar' => $user->avatar,
            'role' => $user->role,
            'level' => $user->level,
            'total_completed_exercises' => $totalCompletedExercises,
            'course_progress' => $courseProgress,
            'purchased_courses_count' => $purchasedCoursesCount,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,

        ]);
    }
    // ✅ Cập nhật thông tin người dùng
    public function update(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::guard('sanctum')->user();

        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Validate các trường gửi lên, thêm validate cho password (optional)
        $validated = $request->validate([
            'phone'   => 'nullable|string|max:20',
            'gender'  => 'nullable|in:male,female,other',
            'address' => 'nullable|string|max:255',
            'avatar'  => 'nullable|image|mimes:jpg,jpeg,png,gif',
            'password' => 'nullable|string|min:6|confirmed', // 'password_confirmation' field required if password sent
        ]);

        // Gán giá trị mới nếu có
        $user->phone   = $validated['phone'] ?? $user->phone;
        $user->gender  = $validated['gender'] ?? $user->gender;
        $user->address = $validated['address'] ?? $user->address;

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $filename = time() . '_' . $file->getClientOriginalName();

            $path = $file->storeAs('avatar', $filename, 'public');

            // Xóa ảnh cũ nếu là ảnh custom (nếu có code xóa bạn thêm vào đây)

            $user->avatar = 'storage/' . $path;
        }

        // Nếu có password mới, mã hóa và cập nhật
        if (!empty($validated['password'])) {
            $user->password = bcrypt($validated['password']);
        }

        // Lưu lại
        $user->save();

        return response()->json([
            'message' => 'Cập nhật thành công',
            'user'    => $user,
        ]);
    }





    //admin 
    public function createUser(Request $request)
    {
        $currentUser = Auth::guard('sanctum')->user();

        // Kiểm tra xem người gọi API có phải là admin không
        if (!$currentUser || $currentUser->role !== 'admin') {
            return response()->json(['error' => 'Bạn không có quyền tạo tài khoản'], 403);
        }

        // Validate input
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'role'     => 'required|in:course_manager,student_support,order_manager', // chỉ các role được phép tạo

        ]);

        // Tạo user
        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => bcrypt($validated['password']),
            'role'     => $validated['role'],

        ]);

        return response()->json([
            'message' => 'Tạo tài khoản thành công',
            'user' => $user
        ]);
    }
    public function listManagers()
    {
        $currentUser = Auth::guard('sanctum')->user();

        if (!$currentUser || $currentUser->role !== 'admin') {
            return response()->json(['error' => 'Bạn không có quyền truy cập'], 403);
        }

        $managers = User::whereIn('role', ['course_manager', 'order_manager', 'student_support'])->get();

        return response()->json($managers);
    }
    public function updateManager(Request $request, $id)
    {
        $currentUser = Auth::guard('sanctum')->user();

        if (!$currentUser || $currentUser->role !== 'admin') {
            return response()->json(['error' => 'Bạn không có quyền chỉnh sửa'], 403);
        }

        $validated = $request->validate([
            'name'     => 'nullable|string|max:255',
            'email'    => 'nullable|email|unique:users,email,' . $id,
            'password' => 'nullable|string|min:6',
            'role'     => 'nullable|in:course_manager,order_manager,student_support',
        ]);

        $user = User::findOrFail($id);

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }

        if (isset($validated['email'])) {
            $user->email = $validated['email'];
        }

        if (isset($validated['password'])) {
            $user->password = bcrypt($validated['password']);
        }

        if (isset($validated['role'])) {
            $user->role = $validated['role'];
        }

        $user->save();

        return response()->json([
            'message' => 'Cập nhật thành công',
            'user' => $user,
        ]);
    }
    public function deleteManager($id)
    {
        $currentUser = Auth::guard('sanctum')->user();

        if (!$currentUser || $currentUser->role !== 'admin') {
            return response()->json(['error' => 'Bạn không có quyền xóa tài khoản'], 403);
        }

        $user = User::findOrFail($id);

        // Không cho xóa chính mình
        if ($user->id == $currentUser->id) {
            return response()->json(['error' => 'Không thể xóa chính bạn'], 403);
        }

        $user->delete();

        return response()->json(['message' => 'Xóa tài khoản thành công']);
    }
    public function toggleBanManager($id)
    {
        $currentUser = Auth::guard('sanctum')->user();

        if (!$currentUser || $currentUser->role !== 'admin') {
            return response()->json(['error' => 'Bạn không có quyền thao tác'], 403);
        }

        $user = User::findOrFail($id);

        $user->is_banned = !$user->is_banned;
        $user->save();

        return response()->json([
            'message' => $user->is_banned ? 'Đã cấm tài khoản' : 'Đã bỏ cấm tài khoản',
            'user' => $user,
        ]);
    }

    public function listStudents(Request $request)
    {
        $query = User::query()->where('role', 'student');

        // Tìm kiếm theo tên hoặc email (nếu có từ khóa)
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%");
            });
        }

        // Phân trang (mặc định 10 học viên / trang)
        $students = $query->orderByDesc('created_at')->paginate(10);

        return response()->json($students);
    }

    public function getStudentCourseStats($id)
    {
        $user = User::findOrFail($id);
        $orders = DB::table('orders')
            ->join('courses', 'orders.course_id', '=', 'courses.id')
            ->where('orders.user_id', $id)
            ->where('orders.status', 'completed')
            ->select('courses.title', 'courses.id', 'orders.created_at')
            ->get();

        return response()->json([
            'student' => $user,
            'total_courses' => $orders->count(),
            'courses' => $orders
        ]);
    }
    public function myCourses()
    {
        $user = Auth::guard('sanctum')->user();

        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $courses = \App\Models\Course::whereHas('orders', function ($query) use ($user) {
            $query->where('user_id', $user->id)
                ->where('status', 'completed');
        })
            ->with('category')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($course) {
                $course->is_bought = true; // ✅ Thêm thủ công flag này
                return $course;
            });

        return response()->json([
            'message' => 'Danh sách khoá học đã mua',
            'courses' => $courses
        ]);
    }
}
