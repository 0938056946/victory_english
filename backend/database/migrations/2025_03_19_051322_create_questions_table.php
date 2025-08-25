<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->text('question_text');
            $table->enum('type', ['multiple_choice', 'short_answer']); // Kiểu câu hỏi
            $table->enum('level', ['easy', 'medium', 'hard']); // Mức độ câu hỏi
            $table->foreignId('lesson_id')->constrained()->onDelete('cascade'); // Khóa ngoại liên kết với bảng lessons
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('questions');
    }

    /**
     * Reverse the migrations.
     */
};
