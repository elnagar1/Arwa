<?php

namespace Tests;

use App\Models\Course;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** A published course with an open lesson, and helpers to act as a visitor, a student or the admin. */
abstract class LearningTestCase extends TestCase
{
    use RefreshDatabase;

    protected Course $course;
    protected Video $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 12:00:00');
        $this->course = Course::create(['title' => 'كورس']);
        $this->lesson = $this->lesson();
    }

    protected function lesson(array $fields = []): Video
    {
        return Video::create(['course_id' => $this->course->id, 'title' => 'درس', 'youtube_url' => 'https://youtu.be/SBs7ExM4UbI', ...$fields]);
    }

    /** The right answer is always the second option. */
    protected function questions(int $count, ?Video $lesson = null): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Question::create([
                'course_id' => $this->course->id, 'video_id' => $lesson?->id, 'text' => "سؤال $i",
                'options' => ['أ', 'ب', 'ج'], 'correct' => 1, 'explanation' => 'الشرح',
            ]);
        }
    }

    protected function exam(array $fields = []): Exam
    {
        return Exam::create([
            'course_id' => $this->course->id, 'title' => 'امتحان', 'duration_minutes' => 10, 'question_count' => 3, 'is_published' => true, ...$fields,
        ]);
    }

    protected function startExam(Exam $exam)
    {
        return $this->postJson('/api/student/attempts', ['type' => 'exam', 'exam_id' => $exam->id]);
    }

    protected function student(string $phone = '01012345678', string $name = 'منى أحمد', string $grade = 'sec_2'): User
    {
        return User::create(['name' => $name, 'username' => $phone, 'password' => 'password1', 'parent_phone' => '01112345678', 'grade' => $grade])->fresh();
    }

    protected function asAdmin(): static
    {
        $this->seed(AdminUserSeeder::class);

        return $this->actingAs(User::where('username', 'admin')->first(), 'sanctum');
    }

    protected function asVisitor(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    protected function startQuiz(?Video $lesson = null): array
    {
        return $this->postJson('/api/student/attempts', ['type' => 'quiz', 'video_id' => ($lesson ?? $this->lesson)->id])->assertCreated()->json();
    }

    protected function submit(string $id, array $answers)
    {
        return $this->postJson("/api/student/attempts/$id/submit", ['answers' => $answers]);
    }
}
