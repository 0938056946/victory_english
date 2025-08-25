<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
class UserCourseProgress extends Model

{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'order_id', // ✅ Thêm dòng này
        'total_exercise',
        'completed_exercise',
        'average_score',
        'status',
        'started_at',
        'completed_at',
    ];
    

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
    public function order()
{
    return $this->belongsTo(Order::class);
}

}