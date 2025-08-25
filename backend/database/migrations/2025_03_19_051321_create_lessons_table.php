<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_path_id')->constrained('learning_paths')->onDelete('cascade');
            $table->string('title');
            $table->text('content')->nullable();
            $table->string('video_url')->nullable();
            $table->integer('order')->default(1);
            $table->enum('status', ['active', 'completed', 'inactive'])->default('active'); // Trạng thái bài học
            $table->integer('duration')->nullable(); // Thời gian ước tính cho bài học
            $table->string('type')->nullable(); // Loại bài học
            $table->string('attachment_url')->nullable(); // Tài liệu đính kèm
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('lessons');
    }
};
