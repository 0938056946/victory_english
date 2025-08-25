<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\User;
use App\Mail\SendNewPasswordMail;

class PasswordResetController extends Controller
{
    public function sendResetPassword(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        $user = User::where('email', $request->email)->first();

        // 🔐 Tạo mật khẩu ngẫu nhiên
        $newPassword = Str::random(10);

        // ✅ Cập nhật mật khẩu mới
        $user->password = Hash::make($newPassword);
        $user->save();

        // ✉️ Gửi email
        Mail::to($user->email)->send(new SendNewPasswordMail($newPassword));

        return response()->json([
            'message' => 'Mật khẩu mới đã được tạo và gửi đến email của bạn.',
        ]);
    }
}
