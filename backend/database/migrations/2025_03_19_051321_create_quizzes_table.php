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
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pool_id')->constrained('question_pools')->onDelete('cascade'); // Thêm pool_id để liên kết với bảng question_pools
            $table->text('question'); // Nội dung câu hỏi
            $table->json('options'); // Các lựa chọn cho câu hỏi
            $table->string('correct_answer'); // Đáp án đúng
            $table->timestamps(); // Thời gian tạo và cập nhật
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('quizzes');
    }
};
