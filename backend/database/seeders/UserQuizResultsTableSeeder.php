<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\UserQuizResult;

class UserQuizResultsTableSeeder extends Seeder
{
    public function run(): void
    {
        UserQuizResult::insert([
            [
                'user_id' => 1,
                'quiz_id' => 1,
                'selected_answer' => 'B',
                'is_correct' => true,
            ],
            [
                'user_id' => 1,
                'quiz_id' => 2,
                'selected_answer' => 'C',
                'is_correct' => false,
            ],
            [
                'user_id' => 1,
                'quiz_id' => 3,
                'selected_answer' => 'D',
                'is_correct' => true,
            ],
        ]);
    }
}
