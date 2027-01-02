<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Image;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->seed(AdminUserSeeder::class);
        $this->actingAs(User::where('username', 'admin')->first(), 'sanctum');
    }

    private function lesson(Course $course, array $fields = []): Video
    {
        return Video::create([
            'course_id' => $course->id,
            'title' => 'درس',
            'youtube_url' => 'https://www.youtube.com/watch?v=SBs7ExM4UbI',
            'notes_url' => 'https://example.com/notes.pdf',
            'quiz_url' => 'https://example.com/quiz',
            ...$fields,
        ]);
    }

    public function test_admin_manages_a_course_and_the_public_sees_it(): void
    {
        $this->signIn();
        $id = $this->postJson('/api/courses', ['title' => 'كورس', 'title_en' => 'Course', 'grade' => 'sec_1'])->assertCreated()->json('id');
        $this->lesson(Course::find($id), ['section' => 'الوحدة الأولى', 'is_free' => true]);

        $this->getJson('/api/courses')->assertJsonPath('0.grade', 'sec_1')->assertJsonPath('0.videos_count', 1);
        $this->getJson("/api/courses/$id")
            ->assertJsonPath('videos.0.section', 'الوحدة الأولى')
            ->assertJsonPath('videos.0.is_free', true);

        $this->postJson('/api/courses', ['title' => 'x', 'grade' => 'sec_9'])->assertJsonValidationErrors(['grade']);
        $this->putJson("/api/courses/$id", ['image_url' => 'https://evil.test/x.png'])->assertJsonValidationErrors(['image_url']);
        $this->putJson("/api/courses/$id", ['title' => ''])->assertJsonValidationErrors(['title']);
    }

    public function test_visitors_cannot_manage_courses(): void
    {
        $course = Course::create(['title' => 'كورس']);

        $this->getJson('/api/courses?admin=1')->assertUnauthorized();
        $this->postJson('/api/courses', ['title' => 'x'])->assertUnauthorized();
        $this->putJson('/api/courses/order', ['ids' => [$course->id]])->assertUnauthorized();
        $this->putJson("/api/courses/{$course->id}/videos/order", ['ids' => [1]])->assertUnauthorized();
    }

    public function test_hidden_courses_and_their_lessons_are_only_for_the_admin(): void
    {
        $course = Course::create(['title' => 'مسودة', 'is_published' => false]);
        $video = $this->lesson($course);

        $this->getJson('/api/courses')->assertJsonCount(0);
        $this->getJson('/api/videos')->assertJsonCount(0);
        $this->getJson("/api/courses/{$course->id}")->assertNotFound();
        $this->getJson("/api/videos/{$video->id}")->assertNotFound();

        $this->signIn();
        $this->getJson('/api/courses?admin=1')->assertJsonCount(1);
        $this->getJson("/api/courses/{$course->id}")->assertOk();
    }

    public function test_links_of_locked_or_closed_lessons_never_reach_visitors(): void
    {
        $course = Course::create(['title' => 'كورس']);
        $locked = $this->lesson($course, ['is_locked' => true]);
        $early = $this->lesson($course, ['available_from' => now()->addDays(2)]);
        $late = $this->lesson($course, ['available_until' => now()->subDays(2)]);
        $open = $this->lesson($course);

        $lists = [
            $this->getJson('/api/videos')->json(),
            $this->getJson("/api/courses/{$course->id}")->json('videos'),
            array_map(fn ($video) => $this->getJson("/api/videos/{$video->id}")->json(), [$locked, $early, $late, $open]),
        ];
        foreach ($lists as $videos) {
            $this->assertSame([null, null, null, 'https://example.com/notes.pdf'], array_column($videos, 'notes_url'));
            $this->assertSame([null, null, null, 'https://example.com/quiz'], array_column($videos, 'quiz_url'));
            $this->assertSame([false, true, true, false], array_column($videos, 'attachments_closed'));
            $this->assertNull($videos[0]['youtube_url']);
            $this->assertNotNull($videos[1]['youtube_url']);
        }
    }

    public function test_attachment_times_are_read_in_egypt_time(): void
    {
        $video = $this->lesson(Course::create(['title' => 'كورس']), ['available_from' => '2027-01-10 10:00:00']);

        $this->travelTo('2027-01-10 07:59:00'); // 09:59 in Cairo
        $this->getJson("/api/videos/{$video->id}")->assertJsonPath('notes_url', null);
        $this->travelTo('2027-01-10 08:01:00'); // 10:01 in Cairo
        $this->getJson("/api/videos/{$video->id}")->assertJsonPath('notes_url', 'https://example.com/notes.pdf');
    }

    public function test_admin_orders_courses_and_lessons(): void
    {
        $this->signIn();
        $ids = array_map(fn ($title) => $this->postJson('/api/courses', ['title' => $title])->json('id'), ['a', 'b']);
        $other = $this->lesson(Course::find($ids[1]), ['sort_order' => 7]);
        $first = $this->lesson(Course::find($ids[0]));
        $second = $this->lesson(Course::find($ids[0]));

        $this->putJson('/api/courses/order', ['ids' => array_reverse($ids)])->assertNoContent();
        $this->assertSame(['b', 'a'], array_column($this->getJson('/api/courses')->json(), 'title'));

        $this->putJson("/api/courses/{$ids[0]}/videos/order", ['ids' => [$second->id, $first->id, $other->id]])->assertNoContent();
        $this->assertSame([$second->id, $first->id], array_column($this->getJson("/api/courses/{$ids[0]}")->json('videos'), 'id'));
        $this->assertSame(7, $other->fresh()->sort_order);
    }

    public function test_a_course_with_lessons_cannot_be_deleted(): void
    {
        $this->signIn();
        $course = Course::create(['title' => 'كورس']);
        $video = $this->lesson($course);

        $this->deleteJson("/api/courses/{$course->id}")->assertConflict()->assertJson(['code' => 'has_videos']);
        $video->delete();
        $this->deleteJson("/api/courses/{$course->id}")->assertNoContent();
    }

    public function test_course_images_survive_the_cleanup_until_replaced(): void
    {
        $this->signIn();
        $image = Image::create(['mime' => 'image/png', 'data' => '']);
        $course = Course::create(['title' => 'كورس', 'image_url' => $image->path()]);
        $this->travel(2)->days();

        $this->postJson('/api/settings', ['platform_name_ar' => 'x'])->assertOk();
        $this->assertNotNull($image->fresh());
        $this->putJson("/api/courses/{$course->id}", ['image_url' => null])->assertOk();
        $this->assertNull($image->fresh());
    }
}
