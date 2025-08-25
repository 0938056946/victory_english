<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Category;

class CategoriesTableSeeder extends Seeder
{
    public function run()
    {
        Category::insert([
            ['name' => 'TOEIC', 'slug' => 'toeic'],
            ['name' => 'IELTS', 'slug' => 'ielts'],
        ]);
    }
}
