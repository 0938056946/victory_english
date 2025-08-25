<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up() {
        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('course_id')->constrained('courses')->onDelete('cascade');
            $table->decimal('score', 5, 2); // Độ ưu tiên (từ 0 đến 1)
            $table->text('reason')->nullable(); // Ví dụ: "Dựa trên lịch sử học tập của bạn"
            $table->timestamps();
        });
    }

    public function down() {
        Schema::dropIfExists('recommendations');
    }
};
