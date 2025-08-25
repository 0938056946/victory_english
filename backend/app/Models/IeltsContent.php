<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class IeltsContent extends Model
{
    use HasFactory;

    protected $table = 'ielts_contents';

    protected $fillable = [
        'id',
        'content',
    ];

    // Quan hệ ngược: 1 nội dung có thể dùng cho nhiều câu hỏi
    public function questions()
    {
        return $this->hasMany(Question::class, 'ielts_content_id');
    }
}
