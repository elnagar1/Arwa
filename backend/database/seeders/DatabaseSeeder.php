<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AdminUserSeeder::class);

        // This seeder runs on every production boot: only a new site gets the starter content.
        if (Setting::exists()) {
            return;
        }

        DB::transaction(fn () => $this->seedStarterContent());
    }

    private function seedStarterContent(): void
    {
        // Seed Settings
        Setting::insert([
            ['key' => 'whatsapp_number', 'value' => '01033466109'],
            ['key' => 'instructor_name_ar', 'value' => 'أ. أروى عبد الرحمن'],
            ['key' => 'instructor_name_en', 'value' => 'Ms. Arwa Abdulrahman'],
            ['key' => 'instructor_role_ar', 'value' => 'أستاذة علوم الحاسب والبرمجة'],
            ['key' => 'instructor_role_en', 'value' => 'Computer Science & Programming Instructor'],
            ['key' => 'instructor_bio_ar', 'value' => 'متخصصة في تبسيط مفاهيم البرمجة والأنظمة العددية للطلاب بخبرة تزيد عن 7 سنوات في تدريس المناهج التقنية.'],
            ['key' => 'instructor_bio_en', 'value' => 'Specialized in simplifying programming concepts and numeral systems for students with over 7 years of experience in teaching technical curricula.'],
            ['key' => 'instructor_image_url', 'value' => '/assets/arwa_profile.jpg'],
        ]);

        $course = \App\Models\Course::create([
            'title' => 'كورس أساسيات علوم الحاسب',
            'title_en' => 'Computer Science Fundamentals',
            'description' => 'مقدمة شاملة لأساسيات الحوسبة والأنظمة العددية والخوارزميات',
            'description_en' => 'A complete introduction to computing, number systems and algorithms',
        ]);

        \App\Models\Video::create([
            'course_id' => $course->id,
            'title' => 'الدرس الأول: مقدمة المنهج',
            'title_en' => 'Lesson 1: Introduction to the Curriculum',
            'description' => 'فيديو تجريبي للدرس الأول',
            'description_en' => 'Sample video for the first lesson',
            'youtube_url' => 'https://www.youtube.com/watch?v=SBs7ExM4UbI',
            'notes_url' => 'https://example.com/notes.pdf',
            'quiz_url' => 'https://forms.gle/dummy1',
            'available_from' => now()->subDay(), // متاح من الأمس
            'available_until' => now()->addDays(7), // متاح لمدة أسبوع
        ]);

        \App\Models\Video::create([
            'course_id' => $course->id,
            'title' => 'الدرس الثاني: الأنظمة العددية (Number Systems)',
            'title_en' => 'Lesson 2: Number Systems',
            'description' => 'شرح أنظمة العد',
            'description_en' => 'Number systems explained',
            'youtube_url' => 'https://www.youtube.com/watch?v=jrie9C4eM3I',
            'notes_url' => 'https://example.com/notes2.pdf',
            'quiz_url' => 'https://forms.gle/dummy2',
            'available_from' => now()->addDays(2), // متاح بعد يومين (مغلق حالياً)
            'available_until' => now()->addDays(9),
        ]);

        \App\Models\Video::create([
            'course_id' => $course->id,
            'title' => 'الدرس الثالث: البوابات المنطقية (Logic Gates)',
            'title_en' => 'Lesson 3: Logic Gates',
            'description' => 'شرح البوابات المنطقية',
            'description_en' => 'Logic gates explained',
            'youtube_url' => 'https://www.youtube.com/watch?v=dummy2',
            'available_from' => null, // متاح دائماً
            'available_until' => null,
            'is_locked' => true,
        ]);
        
        \App\Models\Video::create([
            'course_id' => $course->id,
            'title' => 'الدرس الرابع: الخوارزميات (Algorithms)',
            'title_en' => 'Lesson 4: Algorithms',
            'description' => 'الخوارزميات والبرمجة',
            'description_en' => 'Algorithms and programming',
            'youtube_url' => 'https://www.youtube.com/watch?v=dummy3',
            'available_from' => null,
            'available_until' => now()->subDay(), // منتهي (مغلق حالياً)
        ]);
    }
}
