<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up() {
        Schema::create('user_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('course_id')->constrained('courses')->onDelete('cascade');
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->onDelete('cascade');
            $table->string('action'); // Ví dụ: 'completed_lesson', 'quiz_attempt'
            $table->decimal('score', 5, 2)->nullable();
            $table->integer('time_spent')->default(0); // Thời gian học (phút)
            $table->timestamps();
        });
    }

    public function down() {
        Schema::dropIfExists('user_activities');
    }
};
