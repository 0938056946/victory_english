<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\CustomVerifyEmail;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * API Đăng nhập
     */
    public function login(Request $request)
    {
       
        // Kiểm tra dữ liệu đầu vào
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // Tìm user theo email
        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json(['message' => 'Email không tồn tại'], 401);
        }
        if ($user->is_banned) {
            return response()->json(['message' => 'Tài khoản của bạn đã bị cấm. Vui lòng liên hệ quản trị viên.'], 403);
        }
        // Kiểm tra mật khẩu
        if (!Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Mật khẩu không đúng'], 401);
        }

        // Tạo token mới
        $token = $user->createToken('AIEnglish')->plainTextToken;

        // ✅ Nếu là admin thì redirect đến trang quản lý

        switch ($user->role) {
            case 'admin':
                $redirect = '/admin/dashboard';
                break;
            case 'course_manager':
                $redirect = '/admin/categories';
                break;
            case 'order_manager':
                $redirect = '/admin/orders';
                break;
            case 'student_support':
                $redirect = '/admin/support';
                break;
            default:
                $redirect = '/';
                break;
        }


        return response()->json([
            'message' => 'Đăng nhập thành công!',
            'token' => $token,
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'redirect' => $redirect
        ]);
    }

    /**
     * API Đăng ký
     */

     
    public function register(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255|unique:users,name',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|string|min:6|confirmed',
            ]);
    
            // Tạo người dùng
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'] ?? 'student',
                'level' => $validated['level'] ?? 'beginner',
            ]);
    
            // Tạo token đăng nhập
            $authToken = $user->createToken('AIEnglish')->plainTextToken;
    
            return response()->json([
                'message' => 'Đăng ký thành công!',
                'token' => $authToken,
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'require_verify' => false,
            ], 201);
    
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Lỗi đăng ký!',
                'message' => $e->getMessage()
            ], 400);
        }
    }
    



    /**
     * API Đăng xuất
     */
    public function logout(Request $request)
    {
        // Xóa tất cả token của user
        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Đăng xuất thành công',
        ]);
    }
}
