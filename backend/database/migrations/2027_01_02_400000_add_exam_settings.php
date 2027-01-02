<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_attempts')->nullable(); // null is unlimited
            $table->dateTime('available_from')->nullable(); // Egypt time, as typed by the admin
            $table->dateTime('available_until')->nullable();
            $table->unsignedTinyInteger('pass_percent')->nullable();
            $table->boolean('show_results')->default(true);
        });

        // Copied from the exam, so they outlive it. ExamController keeps them up to date.
        Schema::table('attempts', function (Blueprint $table) {
            $table->unsignedTinyInteger('pass_percent')->nullable();
            $table->boolean('results_hidden')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('attempts', fn (Blueprint $table) => $table->dropColumn(['pass_percent', 'results_hidden']));
        Schema::table('exams', fn (Blueprint $table) => $table->dropColumn([
            'max_attempts', 'available_from', 'available_until', 'pass_percent', 'show_results',
        ]));
    }
};
