<?php

namespace Tests\Feature;

use App\Models\Question;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\LearningTestCase;

class ExamTest extends LearningTestCase
{
    private function row(array $changes = []): array
    {
        return ['text' => 'سؤال؟', 'options' => ['أ', 'ب'], 'correct' => 0, 'difficulty' => 'easy', ...$changes];
    }

    public function test_visitor_takes_a_quiz_and_sees_answers_only_after_submitting(): void
    {
        $this->questions(3, $this->lesson);
        $quiz = $this->startQuiz();

        $this->assertCount(3, $quiz['questions']);
        foreach ([$quiz, $this->getJson("/api/student/attempts/{$quiz['id']}")->json()] as $open) {
            $this->assertStringNotContainsString('correct', json_encode($open));
            $this->assertStringNotContainsString('explanation', json_encode($open));
        }

        $this->submit($quiz['id'], [1, 0, null])->assertOk()
            ->assertJsonPath('score', 1)->assertJsonPath('questions.0.correct', 1)->assertJsonPath('questions.0.explanation', 'الشرح');
        // Once submitted, the result is final.
        $this->submit($quiz['id'], [1, 1, 1])->assertJsonPath('score', 1);
        $this->putJson("/api/student/attempts/{$quiz['id']}", ['answers' => [1, 1, 1]])->assertConflict();
    }

    public function test_late_answers_do_not_count(): void
    {
        $this->questions(3);
        $exam = $this->exam();
        $attempt = $this->postJson('/api/student/attempts', ['type' => 'exam', 'exam_id' => $exam->id])->assertJsonPath('seconds_left', 600)->json();
        $this->putJson("/api/student/attempts/{$attempt['id']}", ['answers' => [1, null, null]])->assertNoContent();

        $this->travel(11)->minutes();
        $this->putJson("/api/student/attempts/{$attempt['id']}", ['answers' => [1, 1, 1]])->assertConflict();
        $this->submit($attempt['id'], [1, 1, 1])->assertOk()->assertJsonPath('score', 1);
    }

    public function test_hidden_or_empty_content_cannot_be_taken(): void
    {
        $this->postJson('/api/student/attempts', ['type' => 'quiz', 'video_id' => $this->lesson->id])->assertConflict();
        $this->questions(2, $this->lesson);
        $draft = $this->exam(['is_published' => false]);
        $exam = $this->exam();
        $this->getJson('/api/exams')->assertJsonCount(1)->assertJsonPath('0.question_count', 2);
        $this->getJson('/api/exams?admin=1')->assertUnauthorized();
        $this->postJson('/api/student/attempts', ['type' => 'exam', 'exam_id' => $draft->id])->assertNotFound();

        $this->lesson->update(['is_locked' => true]);
        $this->postJson('/api/student/attempts', ['type' => 'quiz', 'video_id' => $this->lesson->id])->assertNotFound();
        $this->course->update(['is_published' => false]);
        $this->postJson('/api/student/attempts', ['type' => 'exam', 'exam_id' => $exam->id])->assertNotFound();
        $this->getJson('/api/exams')->assertJsonCount(0);
    }

    public function test_mistakes_are_collected_until_answered_right(): void
    {
        $this->questions(3, $this->lesson);
        $quiz = $this->startQuiz();
        $this->submit($quiz['id'], [1, 0, 0]);
        $ids = ['attempt_ids' => [$quiz['id']], 'video_ids' => [$this->lesson->id]];

        $this->postJson('/api/student/progress', $ids)
            ->assertJsonPath('mistakes_count', 2)->assertJsonPath('mistakes.0.answer', 0)
            ->assertJsonPath('topics.0.right', 1)->assertJsonPath('topics.0.total', 3)->assertJsonPath('courses.0.done', 1);

        $retry = $this->postJson('/api/student/attempts', ['type' => 'mistakes', ...$ids])->assertCreated()->json();
        $this->assertCount(2, $retry['questions']);
        $this->submit($retry['id'], [1, 1])->assertJsonPath('score', 2);
        $this->postJson('/api/student/progress', ['attempt_ids' => [$quiz['id'], $retry['id']]])->assertJsonPath('mistakes_count', 0);
    }

    public function test_old_results_do_not_change_when_a_question_is_edited_or_deleted(): void
    {
        $this->questions(1, $this->lesson);
        $quiz = $this->startQuiz();
        Question::query()->delete();

        $this->submit($quiz['id'], [1])->assertJsonPath('score', 1)->assertJsonPath('questions.0.text', 'سؤال 1');
    }

    public function test_admin_manages_and_imports_questions(): void
    {
        $this->asAdmin();
        $target = ['course_id' => $this->course->id, 'video_id' => $this->lesson->id];
        $id = $this->postJson('/api/questions', [...$target, ...$this->row()])->assertCreated()->json('id');
        $this->putJson("/api/questions/$id", [...$target, ...$this->row(['correct' => 1])])->assertJsonPath('correct', 1);

        $this->postJson('/api/questions/import', [...$target, 'rows' => [$this->row(), $this->row(['options_en' => ['a', 'b']])]])->assertJsonPath('count', 2);
        $this->postJson('/api/questions/import', [...$target, 'rows' => [$this->row(), $this->row(['correct' => 2])]])
            ->assertJsonValidationErrors(['rows.1.correct']);
        $this->getJson("/api/questions?course_id={$this->course->id}")->assertJsonCount(3);

        $this->deleteJson("/api/courses/{$this->course->id}")->assertConflict();
        $this->deleteJson("/api/questions/$id")->assertNoContent();
    }

    #[TestWith([['options' => ['أ']], 'options'])]
    #[TestWith([['correct' => 2], 'correct'])]
    #[TestWith([['options_en' => ['a']], 'options_en'])]
    #[TestWith([['difficulty' => 'x'], 'difficulty'])]
    #[TestWith([['text' => ''], 'text'])]
    public function test_bad_questions_are_rejected(array $changes, string $field): void
    {
        $this->asAdmin()->postJson('/api/questions', ['course_id' => $this->course->id, ...$this->row($changes)])->assertJsonValidationErrors([$field]);
    }

    public function test_visitors_cannot_read_the_question_bank(): void
    {
        $this->getJson("/api/questions?course_id={$this->course->id}")->assertUnauthorized();
        $this->postJson('/api/exams', [])->assertUnauthorized();
        $this->actingAs($this->student(), 'sanctum')->getJson("/api/questions?course_id={$this->course->id}")->assertForbidden();
    }
}
