<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** English text for the starter content, keyed by table and Arabic title. */
    private const STARTER = [
        'courses' => [
            'كورس أساسيات علوم الحاسب' => ['Computer Science Fundamentals', 'A complete introduction to computing, number systems and algorithms'],
        ],
        'videos' => [
            'الدرس الأول: مقدمة المنهج' => ['Lesson 1: Introduction to the Curriculum', 'Sample video for the first lesson'],
            'الدرس الثاني: الأنظمة العددية (Number Systems)' => ['Lesson 2: Number Systems', 'Number systems explained'],
            'الدرس الثالث: البوابات المنطقية (Logic Gates)' => ['Lesson 3: Logic Gates', 'Logic gates explained'],
            'الدرس الرابع: الخوارزميات (Algorithms)' => ['Lesson 4: Algorithms', 'Algorithms and programming'],
        ],
    ];

    public function up(): void
    {
        foreach (self::STARTER as $tableName => $translations) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('title_en')->nullable()->after('title');
                $table->text('description_en')->nullable()->after('description');
            });

            foreach ($translations as $title => [$titleEn, $descriptionEn]) {
                DB::table($tableName)->where('title', $title)->update([
                    'title_en' => $titleEn,
                    'description_en' => $descriptionEn,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::STARTER) as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn(['title_en', 'description_en']));
        }
    }
};
