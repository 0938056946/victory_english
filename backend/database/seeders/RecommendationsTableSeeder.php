<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Recommendation;

class RecommendationsTableSeeder extends Seeder {
    public function run() {
        Recommendation::insert([
            ['user_id' => 1, 'course_id' => 2, 'score' => 0.95, 'reason' => 'Dựa trên lịch sử học tập của bạn'],
            ['user_id' => 1, 'course_id' => 3, 'score' => 0.89, 'reason' => 'Bạn đã học khóa giao tiếp, nên có thể học ngữ pháp'],
            ['user_id' => 1, 'course_id' => 1, 'score' => 0.78, 'reason' => 'Khóa học dành cho trình độ beginner'],
        ]);
    }
}

