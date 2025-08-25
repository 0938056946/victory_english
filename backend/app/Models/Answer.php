<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Answer extends Model
{
    use HasFactory;

    protected $table = 'answers';

    protected $fillable = [
        'user_id',
        'question_id',
        'user_answer',
        'is_correct',
        'answered_at',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'answered_at' => 'datetime',
    ];

    // Liên kết với người dùng
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Liên kết với câu hỏi
    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
