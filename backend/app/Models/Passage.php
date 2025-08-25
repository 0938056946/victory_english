<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Passage extends Model
{
    use HasFactory;

    protected $fillable = [
    
        'title',
        'content',
        'image_url',
        'exercise_part_id',
    ];

    public function questions()
    {
        return $this->hasMany(Question::class, 'passage_id');
    }

    public function getImageUrlAttribute($value)
    {
        return $value ? asset("storage/exercises/img/{$value}") : null;
    }
}
