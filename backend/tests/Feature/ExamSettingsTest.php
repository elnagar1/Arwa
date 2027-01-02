<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\LearningTestCase;

class ExamSettingsTest extends LearningTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->questions(3, $this->lesson);
    }

    private function asStudent(?User $student = null): User
    {
        $student ??= $this->student();
        $this->asVisitor()->actingAs($student, 'sanctum');

        return $student;
    }

    private function change(Exam $exam, array $changes)
    {
        $this->asVisitor();

        return $this->asAdmin()->putJson("/api/exams/{$exam->id}", [
            ...$exam->only(['course_id', 'title', 'duration_minutes', 'question_count']), ...$changes,
        ]);
    }

    public function test_limited_exam_needs_an_account_and_stops_at_the_limit(): void
    {
        $exam = $this->exam(['max_attempts' => 2]);
        $this->startExam($exam)->assertConflict()->assertJsonPath('code', 'login_required');

        $this->asStudent();
        $this->getJson('/api/student/exams')->assertJsonPath('0.attempts_left', 2)->assertJsonPath('0.blocked', null);
        $first = $this->startExam($exam)->assertCreated()->json('id');
        // Leaving and coming back continues the same attempt.
        $this->startExam($exam)->assertOk()->assertJsonPath('id', $first);
        $this->getJson('/api/student/exams')->assertJsonPath('0.unfinished', true)->assertJsonPath('0.attempts_left', 1);
        $this->submit($first, [1, 1, 1])->assertJsonPath('can_retry', true);
        $this->submit($this->startExam($exam)->assertCreated()->json('id'), [0, 0, 0])->assertJsonPath('can_retry', false);

        $this->startExam($exam)->assertConflict()->assertJsonPath('code', 'no_attempts_left');
        $this->getJson('/api/student/exams')->assertJsonPath('0.blocked', 'no_attempts_left')->assertJsonPath('0.attempts_left', 0);
        $this->asStudent($this->student('01000000002'));
        $this->startExam($exam)->assertCreated();
    }

    public function test_abandoned_limited_exam_is_graded_with_the_saved_answers(): void
    {
        $exam = $this->exam(['max_attempts' => 1]);
        $student = $this->asStudent();
        $id = $this->startExam($exam)->json('id');
        $this->putJson("/api/student/attempts/$id", ['answers' => [1, 1, null]])->assertNoContent();
        $this->travel(11)->minutes();

        $this->postJson('/api/student/progress')->assertJsonPath('attempts.0.score', 2)->assertJsonPath('points', 4);
        $this->assertEquals('2027-01-10 12:10:00', Attempt::find($id)->submitted_at->toDateTimeString());
        $this->startExam($exam)->assertConflict();
        $this->submit($id, [1, 1, 1])->assertJsonPath('score', 2);
        $this->asVisitor();
        $this->asAdmin()->getJson("/api/students/{$student->id}")->assertJsonPath('progress.attempts.0.score', 2);
    }

    public function test_exams_without_a_limit_work_as_before(): void
    {
        $exam = $this->exam();
        $this->assertNotSame($this->startExam($exam)->assertCreated()->json('id'), $this->startExam($exam)->assertCreated()->json('id'));
        $this->asStudent();
        $this->startExam($exam)->assertCreated();
        $this->travel(11)->minutes();
        $this->postJson('/api/student/progress')->assertJsonPath('attempts', []);
    }

    public function test_opening_times_are_in_egypt_time(): void
    {
        // It is 14:00 in Cairo.
        $exam = $this->exam(['available_from' => '2027-01-10 14:30:00', 'available_until' => '2027-01-10 15:00:00']);
        $this->startExam($exam)->assertConflict()->assertJsonPath('code', 'not_open');
        $this->getJson('/api/student/exams')->assertJsonPath('0.blocked', 'not_open');

        $this->travel(35)->minutes();
        $attempt = $this->startExam($exam)->assertCreated()->json('id');
        $this->travel(26)->minutes();
        $this->startExam($exam)->assertConflict()->assertJsonPath('code', 'closed');

        // Whoever started before closing keeps the full time.
        $exam->update(['available_from' => null, 'available_until' => '2027-01-10 15:04:00']);
        $late = $this->startExam($exam)->assertCreated()->json('id');
        $this->travel(5)->minutes();
        $this->submit($late, [1, 1, 1])->assertOk()->assertJsonPath('score', 3)->assertJsonPath('can_retry', false);
    }

    public function test_pass_mark(): void
    {
        $exam = $this->exam(['pass_percent' => 60]);
        $this->asStudent();
        $this->submit($this->startExam($exam)->assertJsonPath('passed', null)->json('id'), [1, 1, 0])->assertJsonPath('passed', true);
        $this->submit($this->startExam($exam)->json('id'), [1, 0, 0])->assertJsonPath('passed', false);
        $this->postJson('/api/student/progress')->assertJsonPath('attempts.*.passed', fn ($passed) => in_array(true, $passed, true) && in_array(false, $passed, true));

        $this->change($exam, ['pass_percent' => 90])->assertOk();
        $this->assertSame([false, false], Attempt::all()->map->passed()->all());
    }

    public function test_hidden_results_reach_only_the_admin_until_shown(): void
    {
        $exam = $this->exam(['show_results' => false, 'pass_percent' => 50]);
        $student = $this->asStudent();
        $id = $this->startExam($exam)->assertJsonPath('results_hidden', true)->json('id');
        foreach ([$this->submit($id, [1, 1, 0]), $this->getJson("/api/student/attempts/$id")] as $response) {
            $response->assertOk()->assertJsonPath('score', null)->assertJsonPath('passed', null)->assertJsonPath('questions', [])->assertJsonPath('answers', []);
        }
        $this->postJson('/api/student/progress')
            ->assertJsonPath('attempts.0.score', null)->assertJsonPath('attempts.0.passed', null)->assertJsonPath('attempts.0.results_hidden', true)
            ->assertJsonPath('mistakes_count', 0)->assertJsonPath('topics', [])->assertJsonPath('points', 0);
        $this->postJson('/api/student/attempts', ['type' => 'mistakes'])->assertConflict();

        $this->asVisitor();
        $this->asAdmin()->getJson("/api/students/{$student->id}")
            ->assertJsonPath('progress.attempts.0.score', 2)->assertJsonPath('progress.attempts.0.passed', true)->assertJsonPath('progress.mistakes_count', 1);

        $this->change($exam, ['show_results' => true, 'pass_percent' => 50])->assertOk();
        $this->asStudent($student);
        $this->getJson("/api/student/attempts/$id")->assertJsonPath('score', 2)->assertJsonCount(3, 'questions');
        $this->postJson('/api/student/progress')->assertJsonPath('mistakes_count', 1)->assertJsonPath('points', 4);
    }

    public function test_hidden_results_stay_hidden_for_visitors_and_after_deleting_the_exam(): void
    {
        $exam = $this->exam(['show_results' => false]);
        $id = $this->startExam($exam)->json('id');
        $this->submit($id, [0, 0, 0])->assertJsonPath('score', null);
        $exam->delete();

        $this->getJson("/api/student/attempts/$id")->assertJsonPath('score', null)->assertJsonPath('questions', [])->assertJsonPath('can_retry', false);
        $this->postJson('/api/student/progress', ['attempt_ids' => [$id]])->assertJsonPath('mistakes_count', 0)->assertJsonPath('attempts.0.score', null);
        $this->asStudent();
        $this->postJson('/api/student/claim', ['attempt_ids' => [$id]])->assertNoContent();
        $this->postJson('/api/student/progress')->assertJsonPath('points', 0)->assertJsonPath('attempts.0.score', null);
    }

    public function test_admin_saves_and_clears_the_settings(): void
    {
        $exam = $this->exam();
        $settings = ['max_attempts' => 2, 'available_from' => '2027-01-10T14:00', 'available_until' => '2027-01-11T14:00', 'pass_percent' => 50, 'show_results' => false];
        $this->change($exam, $settings)->assertOk();
        $this->getJson('/api/exams?admin=1')->assertJsonPath('0.available_from', '2027-01-10T14:00:00.000000Z')->assertJsonPath('0.show_results', false);

        $this->change($exam, ['max_attempts' => null, 'available_from' => null, 'available_until' => '2027-01-11T14:00', 'pass_percent' => null])->assertOk();
        $this->assertNull($exam->fresh()->max_attempts);
        $this->assertNull($exam->fresh()->available_from);
    }

    #[TestWith([['max_attempts' => 0], 'max_attempts'])]
    #[TestWith([['pass_percent' => 101], 'pass_percent'])]
    #[TestWith([['available_from' => '2027-01-11T14:00', 'available_until' => '2027-01-10T14:00'], 'available_until'])]
    public function test_bad_settings_are_rejected(array $changes, string $field): void
    {
        $this->change($this->exam(), $changes)->assertJsonValidationErrors([$field]);
    }
}
