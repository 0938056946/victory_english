<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Exercise extends Model
{
    use HasFactory;
    protected $appends = ['audio_url', 'video_lesson_url', 'resource_url'];

    protected $fillable = [
        'lesson_id',
        'title',
        'skill',
        'level',
        'description',
        'video_lesson',
        'audio_url',
        'resource_url'

    ];

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    // Video lesson URL
    public function getVideoLessonUrlAttribute()
    {
        $filename = $this->attributes['video_lesson'] ?? null;
        return $filename ? asset('storage/exercises/video/' . $filename) : null;
    }

    public function getResourceUrlAttribute()
    {
        $filename = $this->attributes['resource_url'] ?? null;
        return $filename ? asset('storage/exercises/' . $filename) : null;
    }

    public function questions()
    {
        return $this->hasMany(Question::class);
    }
    public function getAudioUrlAttribute()
    {
        if (!$this->attributes['audio_url']) {
            return null;
        }

        return asset('storage/exercises/listening/' . $this->attributes['audio_url']);
    }

    public function showQuestions($id)
    {
        $exercise = Exercise::with(['questions.options'])
            ->findOrFail($id);

        return response()->json($exercise);
    }
}
