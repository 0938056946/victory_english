<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlacementTestQuestion extends Model
{
    protected $table = 'placement_test_questions';

    protected $fillable = ['placement_test_id', 'question_test_id'];

    public function test()
    {
        return $this->belongsTo(PlacementTest::class, 'placement_test_id');
    }

    public function question()
    {
        return $this->belongsTo(QuestionTest::class, 'question_test_id');
    }
}
