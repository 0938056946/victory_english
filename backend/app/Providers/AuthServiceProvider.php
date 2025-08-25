<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
class AuthServiceProvider extends ServiceProvider

{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot()
{
    
    ResetPassword::createUrlUsing(function ($user, string $token) {
        return 'http://localhost:3000/reset-password?token=' . $token . '&email=' . urlencode($user->email);
    });
    
}

}
