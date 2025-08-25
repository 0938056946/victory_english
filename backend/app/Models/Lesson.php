<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'title',
        'content',
        'video_url',
        'status',
    ];

    public function courses()
{
    return $this->belongsToMany(Course::class, 'course_lesson_links', 'lesson_id', 'course_id');
}


    public function getStatusLabel(): string
    {
        return match ($this->status) {
            'not_started' => 'Chưa bắt đầu',
            'in_progress' => 'Đang học',
            'completed'   => 'Hoàn thành',
            default       => 'Không xác định',
        };
    }

    public function getVideoUrlAttribute($value)
    {
        return $value ? asset($value) : null;
    }
    public function exercises()
    {
        return $this->hasMany(Exercise::class);
    }
    public function courseLinks()
{
    return $this->hasMany(CourseLessonLink::class, 'lesson_id');
}

}
