<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlacementTest extends Model
{
    protected $fillable = [
        'user_id',
        'test_type',
        'score',
        'status',
        'started_at',
        'completed_at',
        'listening_score',
        'reading_score',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'listening_score' => 'float',
        'reading_score' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(PlacementTestAnswer::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PlacementTestQuestion::class);
    }
}
