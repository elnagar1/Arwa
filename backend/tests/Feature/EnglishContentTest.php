<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Video;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnglishContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_english_text_and_the_public_can_read_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $token = $this->postJson('/api/login', ['username' => 'admin', 'password' => 'admin'])->json('token');

        $id = $this->withToken($token)->postJson('/api/videos', [
            'course_id' => Course::first()->id,
            'title' => 'درس',
            'title_en' => 'Lesson',
            'description_en' => 'About it',
            'youtube_url' => 'https://www.youtube.com/watch?v=SBs7ExM4UbI',
        ])->assertCreated()->json('id');
        $this->withToken($token)->putJson("/api/videos/$id", ['title_en' => 'New lesson'])->assertOk();

        $this->getJson("/api/videos/$id")->assertJson(['title' => 'درس', 'title_en' => 'New lesson', 'description_en' => 'About it']);
    }

    public function test_migration_translates_only_the_starter_lessons(): void
    {
        $this->seed(DatabaseSeeder::class);
        Video::query()->update(['title_en' => null]);
        Video::first()->update(['title' => 'عنوان كتبه الأدمن']);

        $migration = require database_path('migrations/2026_12_26_100000_add_english_content_to_courses_and_videos.php');
        $migration->down();
        $migration->up();

        $this->assertSame(
            [null, 'Lesson 2: Number Systems', 'Lesson 3: Logic Gates', 'Lesson 4: Algorithms'],
            Video::orderBy('id')->pluck('title_en')->all()
        );
    }
}
