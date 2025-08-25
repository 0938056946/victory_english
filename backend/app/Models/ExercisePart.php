<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExercisePart extends Model
{
    use HasFactory;

    protected $fillable = [
        'id',
        'exercise_id',
        'name',
    ];

    // Mối quan hệ: 1 phần bài có nhiều câu hỏi
    public function questions()
    {
        return $this->hasMany(Question::class, 'exercise_part_id');
    }

    public function exercise()
    {
        return $this->belongsTo(Exercise::class);
    }
}
