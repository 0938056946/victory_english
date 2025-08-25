<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlacementTestVersion extends Model
{
    protected $fillable = [
        'title',
        'description',
        'audio_url',
                'test_type', // ✅ Thêm dòng này
    ];

    /**
     * Các câu hỏi thuộc version này
     */
    public function questions()
    {
        return $this->hasMany(QuestionTest::class, 'placement_test_version_id');
    }

    /**
     * Các lượt làm bài test của user thuộc version này
     */
    public function placementTests()
    {
        return $this->hasMany(PlacementTest::class, 'placement_test_version_id');
    }
    public function getAudioUrlAttribute($value)
{
    return $value ? asset("storage/exercises/listening/{$value}") : null;
}
}
