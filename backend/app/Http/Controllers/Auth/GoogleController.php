<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;
use Illuminate\Support\Str;

class GoogleController extends Controller
{
    // chuyển hướng tới Google (thêm stateless)
    public function redirect()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    // xử lý phản hồi Google (thêm stateless)
    public function callback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();

            if (!$googleUser || !$googleUser->getEmail()) {
                throw new \Exception('Không nhận được email từ Google.');
            }

            $user = User::updateOrCreate(
                ['email' => $googleUser->getEmail()],
                [
                    'google_id' => $googleUser->getId(),
                    'name' => $googleUser->getName(),
                    'password' => bcrypt(Str::random(24)),
                ]
            );

            $token = $user->createToken('google-token')->plainTextToken;

            // 🔥 Trả về đúng frontend ở cổng 3000
            return redirect("http://127.0.0.1:3000/google-auth?token={$token}&name={$user->name}");
        } catch (\Throwable $th) {
            return redirect("http://127.0.0.1:3000/sign-in?error=" . urlencode($th->getMessage()));
        }
    }
}
