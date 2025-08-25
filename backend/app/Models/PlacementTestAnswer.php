<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlacementTestAnswer extends Model
{
    protected $fillable = [
        'placement_test_id',
        'question_test_id',
        'user_answer',
        'is_correct',
        'answered_at',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'answered_at' => 'datetime',
    ];

    public function test(): BelongsTo
    {
        return $this->belongsTo(PlacementTest::class, 'placement_test_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuestionTest::class, 'question_test_id');
    }
}
