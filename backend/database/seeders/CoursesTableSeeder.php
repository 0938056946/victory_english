<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Course;

class CoursesTableSeeder extends Seeder
{
    public function run()
    {
        Course::insert([
            [
                'title' => 'TOEIC Listening & Reading 500+',
                'description' => 'Khóa học giúp bạn luyện thi TOEIC từ trình độ cơ bản đến 500+ điểm.',
                'teacher_id' => 2,
                'category_id' => 1, // giả sử category_id 1 là TOEIC
                'level' => 'beginner',
                'price' => 400000,
                'duration' => 30,
                'status' => 'active',
            ],
            [
                'title' => 'IELTS Writing Task 1 & 2 Intensive',
                'description' => 'Chuyên sâu về kỹ năng viết IELTS cho mục tiêu 6.5 trở lên.',
                'teacher_id' => 2,
                'category_id' => 2, // giả sử category_id 2 là IELTS
                'level' => 'advanced',
                'price' => 1200000,
                'duration' => 45,
                'status' => 'active',
            ],
        ]);
    }
}
