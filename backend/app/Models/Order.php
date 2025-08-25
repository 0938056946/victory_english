<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'amount',
        'payment_method',
        'vnp_txn_ref',
        'vnpay_payment_status',
        'status',
    
        // 🔽 Các trường mới thêm
        'original_price',
        'discount_price',
        'discount_percent',
        'discount_start',
        'discount_end',
    ];
    
    

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }


    public function getFormattedAmountAttribute()
    {
        return number_format($this->amount, 2, ',', '.');
    }
    public function getCreatedAtFormattedAttribute()
{
    return optional($this->created_at)->format('Y-m-d H:i:s');
}

}
