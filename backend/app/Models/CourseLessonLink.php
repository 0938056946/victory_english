<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseLessonLink extends Model
{
    protected $table = 'course_lesson_links';

    protected $fillable = [
        'course_id',
        'lesson_id',
        'expected_score',
        'order',
        'is_trial',
        'is_checkpoint',
        'is_final'
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }
}
