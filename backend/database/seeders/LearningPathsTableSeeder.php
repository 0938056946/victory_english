<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\LearningPath;

class LearningPathsTableSeeder extends Seeder
{
    public function run()
    {
        LearningPath::insert([
            ['course_id' => 1, 'title' => 'TOEIC Listening Basics', 'description' => 'Lộ trình luyện nghe TOEIC cho người mới bắt đầu'],
            ['course_id' => 2, 'title' => 'IELTS Writing Task 1', 'description' => 'Lộ trình luyện viết báo cáo trong IELTS'],
            ['course_id' => 2, 'title' => 'IELTS Speaking Fluency', 'description' => 'Rèn luyện sự trôi chảy trong phần thi nói'],
        ]);
    }
}
