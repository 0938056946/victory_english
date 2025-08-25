<?php

namespace Database\Seeders;
use Illuminate\Database\Seeder;
use App\Models\UserActivity;

class UserActivityTableSeeder extends Seeder {
    public function run() {
        UserActivity::insert([
            ['user_id' => 1, 'course_id' => 1, 'lesson_id' => 1, 'action' => 'completed_lesson', 'score' => null, 'time_spent' => 30],
            ['user_id' => 1, 'course_id' => 2, 'lesson_id' => 2, 'action' => 'quiz_attempt', 'score' => 8.5, 'time_spent' => 45],
            ['user_id' => 1, 'course_id' => 3, 'lesson_id' => 3, 'action' => 'completed_lesson', 'score' => null, 'time_spent' => 20],
        ]);
    }
}

