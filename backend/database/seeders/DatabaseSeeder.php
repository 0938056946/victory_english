<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Gọi tất cả các Seeder
        $this->call([

            CategoriesTableSeeder::class,
            CoursesTableSeeder::class,
            LearningPathsTableSeeder::class, // 👈 Thêm
            LessonsTableSeeder::class,
            ExercisesTableSeeder::class,     // 👈 Thêm
            QuizzesTableSeeder::class,
            EnrollmentsTableSeeder::class,
            UserActivityTableSeeder::class,
            RecommendationsTableSeeder::class,
            UserQuizResultsTableSeeder::class, // (nếu có)
        ]);
    }
}
