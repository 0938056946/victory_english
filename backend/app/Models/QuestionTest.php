<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionTest extends Model
{
    protected $fillable = [
        'placement_test_version_id',
        'test_type',
        'skill',
        'exercise_part_id',
        'passage_id',
        'ielts_content_id',
        'question_text',
        'image_url',
        'audio_url',
        'type',
        'correct_answer',
        'explanation',
        'order',
    ];

    /**
     * Danh sách lựa chọn của câu hỏi (dành cho multiple choice)
     */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOptionTest::class);
    }

    /**
     * Liên kết passage (nếu là câu theo đoạn văn)
     */
    public function passage(): BelongsTo
    {
        return $this->belongsTo(Passage::class);
    }

    /**
     * Liên kết nội dung IELTS
     */
    public function ieltsContent(): BelongsTo
    {
        return $this->belongsTo(IeltsContent::class, 'ielts_content_id');
    }

    /**
     * Liên kết với part (Part 1-7 TOEIC, Section IELTS)
     */
    public function exercisePart(): BelongsTo
    {
        return $this->belongsTo(ExercisePart::class, 'exercise_part_id');
    }

    /**
     * Trả về đường dẫn ảnh đầy đủ
     */
    public function getImageUrlAttribute($value): ?string
    {
        return $value ? asset("storage/exercises/img/{$value}") : null;
    }

    /**
     * Trả về đường dẫn audio đầy đủ
     */
    public function getAudioUrlAttribute($value): ?string
    {
        return $value ? asset("storage/exercises/listening/{$value}") : null;
    }
    /**
     * Liên kết đề kiểm tra đầu vào
     */
    public function placementTestVersion(): BelongsTo
    {
        return $this->belongsTo(PlacementTestVersion::class);
    }
}
