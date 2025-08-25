<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TrialAccess extends Model
{
    use HasFactory;

    public $timestamps = false; // ✅ Tắt timestamps

    protected $fillable = [
        'user_id',
        'course_id',
        'started_at',
        'expired_at',
    ];

    protected $dates = ['started_at', 'expired_at'];
}
