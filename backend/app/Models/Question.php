<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    protected $fillable = [
        'exercise_id',
        'exercise_part_id',
        'passage_id',
        'content',
        'image_url',
        'audio_url',
        'type',
        'correct_answer',
        'explanation',
        'order',
        'test_type',
        'skill',
        'ielts_content_id'
    ];



    protected $appends = ['correct_answer'];
    public function options()
    {
        return $this->hasMany(QuestionOption::class);
    }

    public function exercise()
    {
        return $this->belongsTo(Exercise::class);
    }
    public function getImageUrlAttribute($value)
    {
        return $value ? asset("storage/exercises/img/{$value}") : null;
    }

    public function getCorrectAnswerAttribute()
    {
        return $this->attributes['correct_answer'] ?? null;
    }
    public function passage()
    {
        return $this->belongsTo(Passage::class, 'passage_id');
    }
    public function ieltsContent()
    {
        return $this->belongsTo(IeltsContent::class, 'ielts_content_id');
    }

    public function exercisePart()
    {
        return $this->belongsTo(\App\Models\ExercisePart::class, 'exercise_part_id', 'id');
    }
}
