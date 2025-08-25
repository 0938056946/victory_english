<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up() {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->enum('role', ['admin', 'student', 'teacher'])->default('student');
            $table->enum('level', ['beginner', 'intermediate', 'advanced'])->nullable();
            $table->json('preferences')->nullable(); // Lưu sở thích học tập
            $table->rememberToken()->nullable();;
            $table->timestamps();
        });
    }

    public function down() {
        Schema::dropIfExists('users');
    }
};
