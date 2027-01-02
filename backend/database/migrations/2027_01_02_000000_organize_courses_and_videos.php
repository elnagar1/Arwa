<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('grade')->nullable();
            $table->string('image_url')->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
        });

        Schema::table('videos', function (Blueprint $table) {
            $table->string('section')->nullable();
            $table->string('section_en')->nullable();
            $table->boolean('is_free')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
        });

        // Existing content keeps the order it was added in.
        DB::table('courses')->update(['sort_order' => DB::raw('id')]);
        DB::table('videos')->update(['sort_order' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['grade', 'image_url', 'is_published', 'sort_order']));
        Schema::table('videos', fn (Blueprint $table) => $table->dropColumn(['section', 'section_en', 'is_free', 'sort_order']));
    }
};
