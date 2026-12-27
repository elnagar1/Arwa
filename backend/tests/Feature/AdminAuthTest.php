<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private function seedLockedVideo(): Video
    {
        $course = Course::create(['title' => 'Course']);

        return Video::create([
            'course_id' => $course->id,
            'title' => 'Locked',
            'youtube_url' => 'https://www.youtube.com/watch?v=secret',
            'is_locked' => true,
        ]);
    }

    private function adminToken(): string
    {
        $this->seed(AdminUserSeeder::class);

        return $this->postJson('/api/login', ['username' => 'admin', 'password' => 'admin'])
            ->assertOk()
            ->json('token');
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        $this->seed(AdminUserSeeder::class);

        $this->postJson('/api/login', ['username' => 'admin', 'password' => 'wrong'])->assertUnauthorized();
        $this->postJson('/api/login', ['username' => 'nobody', 'password' => 'admin'])->assertUnauthorized();
    }

    public function test_login_is_rate_limited(): void
    {
        $body = ['username' => 'admin', 'password' => 'wrong'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', $body)->assertUnauthorized();
        }

        $this->postJson('/api/login', $body)->assertTooManyRequests();
    }

    public static function protectedRoutes(): array
    {
        return [
            ['POST', '/api/courses'], ['PUT', '/api/courses/1'], ['DELETE', '/api/courses/1'],
            ['POST', '/api/videos'], ['PUT', '/api/videos/1'], ['DELETE', '/api/videos/1'],
            ['GET', '/api/bookings'], ['PUT', '/api/bookings/1'], ['DELETE', '/api/bookings/1'],
            ['POST', '/api/groups'], ['PUT', '/api/groups/1'], ['DELETE', '/api/groups/1'], ['GET', '/api/groups?admin=1'],
            ['POST', '/api/settings'], ['POST', '/api/images'], ['GET', '/api/videos?admin=1'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_guests_cannot_use_admin_routes(string $method, string $uri): void
    {
        // Not the *Json helpers: a client without a JSON Accept header must get 401 too.
        $this->call($method, $uri)->assertUnauthorized();
    }

    public function test_students_cannot_log_in_or_use_admin_routes(): void
    {
        $student = User::factory()->create(['username' => 'student', 'password' => 'password'])->fresh();

        $this->postJson('/api/login', ['username' => 'student', 'password' => 'password'])->assertUnauthorized();
        $this->actingAs($student, 'sanctum')->postJson('/api/settings', ['a' => 'b'])->assertForbidden();
    }

    public function test_admin_can_manage_content_until_logout(): void
    {
        $video = $this->seedLockedVideo();
        $this->withToken($this->adminToken());

        $this->postJson('/api/settings', ['whatsapp_number' => '0100'])->assertOk();
        $this->getJson('/api/videos?admin=1')->assertOk()->assertJsonPath('0.youtube_url', $video->youtube_url);
        $this->putJson("/api/videos/{$video->id}", ['title' => 'New'])->assertOk();

        $this->postJson('/api/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/settings', ['whatsapp_number' => '0111'])->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->withToken($this->adminToken());
        $this->app['auth']->forgetGuards();
        $this->travel(13)->hours();

        $this->postJson('/api/settings', ['whatsapp_number' => '0100'])->assertUnauthorized();
    }

    public function test_locked_video_url_is_hidden_from_the_public(): void
    {
        $video = $this->seedLockedVideo();

        $this->getJson('/api/videos')->assertOk()->assertJsonPath('0.youtube_url', null);
        $this->getJson("/api/videos/{$video->id}")->assertOk()->assertJsonPath('youtube_url', null);
        $this->getJson("/api/courses/{$video->course_id}")->assertOk()->assertJsonPath('videos.0.youtube_url', null);
    }

    #[TestWith([null])]
    #[TestWith(['admin'])]
    public function test_seeder_refuses_a_weak_password_in_production(?string $password): void
    {
        $this->app['env'] = 'production';
        config(['auth.admin.password' => $password]);

        $this->expectException(RuntimeException::class);
        (new AdminUserSeeder)->run();
    }

    public function test_reseeding_keeps_the_admins_content(): void
    {
        $this->seed();
        Video::query()->delete();
        Setting::where('key', 'whatsapp_number')->update(['value' => '0111']);

        $this->seed();

        $this->assertSame(0, Video::count());
        $this->assertSame(1, User::count());
        $this->assertSame('0111', Setting::where('key', 'whatsapp_number')->value('value'));
    }
}
