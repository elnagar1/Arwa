<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Students sign in with their mobile number, kept in "username", and give no email.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('parent_phone', 20)->nullable();
            $table->string('grade', 20)->nullable();
            $table->boolean('on_leaderboard')->default(true);
        });

        Schema::create('lesson_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'video_id']);
        });

        Schema::create('point_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 50); // what they are for, e.g. "quiz:12", so nothing counts twice
            $table->unsignedSmallInteger('points');
            $table->timestamps();
            $table->unique(['user_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('daily_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->json('question'); // a copy, like in attempts
            $table->unsignedTinyInteger('answer');
            $table->boolean('is_correct');
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_answers');
        Schema::dropIfExists('point_entries');
        Schema::dropIfExists('lesson_completions');
        // email stays nullable: students have none.
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['parent_phone', 'grade', 'on_leaderboard']));
    }
};
