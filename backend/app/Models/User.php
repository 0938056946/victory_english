<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail; // Thêm dòng này!
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract; // ✅ interface
use Illuminate\Auth\Passwords\CanResetPassword as CanResetPasswordTrait;   // ✅ trait


class User extends Authenticatable implements MustVerifyEmail, CanResetPasswordContract
{
    use HasFactory, Notifiable, HasApiTokens, CanResetPasswordTrait;


    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'level',
        'preferences',
        'google_id',
        'phone',       // ✅ thêm mới
        'gender',      // ✅ thêm mới
        'address',
        'avatar',
        'is_banned',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'preferences' => 'array',
        'email_verified_at' => 'datetime',
    ];

    // Danh sách đơn hàng của user
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    // Các khóa học đã mua (thông qua bảng orders)
    public function purchasedCourses()
    {
        return $this->belongsToMany(Course::class, 'orders')
            ->withPivot('amount', 'status', 'payment_method')
            ->wherePivot('status', '!=', 'cancelled');
    }

    // Kiểm tra user đã mua khóa học chưa
    public function hasPurchasedCourse($course)
    {
        return Order::where('user_id', $this->id)
            ->where('course_id', $course->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
    }

    public function getAvatarAttribute($value)
    {
        if (!$value) {
            return null;
        }
    
        // Nếu đã là URL rồi thì return luôn
        if (str_starts_with($value, 'http')) {
            return $value;
        }
    
        // Trả về đường dẫn đầy đủ
        return asset($value); 
    }
  
}
