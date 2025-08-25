<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Quiz;

class QuizzesTableSeeder extends Seeder
{
    public function run()
    {
        Quiz::insert([
            [
                'exercise_id' => 1,
                'question' => 'What is the man doing in the picture?',
                'options' => json_encode(['A' => 'Reading a book', 'B' => 'Using a computer', 'C' => 'Cooking', 'D' => 'Driving']),
                'correct_answer' => 'B',
            ],
            [
                'exercise_id' => 2,
                'question' => 'Which tense is commonly used in IELTS Writing Task 1 when describing trends?',
                'options' => json_encode(['A' => 'Past Simple', 'B' => 'Present Simple', 'C' => 'Present Perfect', 'D' => 'Future Simple']),
                'correct_answer' => 'A',
            ],
            [
                'exercise_id' => 3,
                'question' => 'Which of the following is a good technique to improve fluency in IELTS Speaking?',
                'options' => json_encode(['A' => 'Memorizing answers', 'B' => 'Using complex grammar only', 'C' => 'Giving short answers', 'D' => 'Using linking words and examples']),
                'correct_answer' => 'D',
            ],
        ]);
    }
}
