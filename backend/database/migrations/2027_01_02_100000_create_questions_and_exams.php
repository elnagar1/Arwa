<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
            $table->text('text');
            $table->text('text_en')->nullable();
            $table->json('options'); // ["...", "..."]
            $table->json('options_en')->nullable(); // same length and order as options
            $table->unsignedTinyInteger('correct'); // index into options
            $table->text('explanation')->nullable();
            $table->text('explanation_en')->nullable();
            $table->string('difficulty', 10)->default('medium');
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('title_en')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('question_count'); // drawn at random from the course's questions
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('attempts', function (Blueprint $table) {
            // Unguessable, because for visitors without an account the id is the only key to an attempt.
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10); // quiz, exam or mistakes
            $table->string('title')->nullable();
            $table->string('title_en')->nullable();
            $table->json('questions'); // a copy, so later edits don't change old results
            $table->json('answers');
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('total');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempts');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('questions');
    }
};
