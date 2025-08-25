<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Lesson;

class LessonsTableSeeder extends Seeder
{
    public function run()
    {
        Lesson::insert([
            ['learning_path_id' => 1, 'title' => 'TOEIC Part 1: Mô tả tranh', 'content' => 'Chiến lược nghe hiểu qua tranh minh họa.', 'video_url' => 'https://example.com/toeic1', 'order' => 1],
            ['learning_path_id' => 2, 'title' => 'Phân tích biểu đồ cột', 'content' => 'Cách mô tả biểu đồ theo cấu trúc 3 phần.', 'video_url' => 'https://example.com/ielts-writing1', 'order' => 1],
            ['learning_path_id' => 3, 'title' => 'Tăng sự trôi chảy khi trả lời', 'content' => 'Kỹ thuật mở rộng câu trả lời trong IELTS Speaking.', 'video_url' => 'https://example.com/ielts-speaking1', 'order' => 1],
        ]);
    }
}
