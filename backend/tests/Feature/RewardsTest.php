<?php

namespace Tests\Feature;

use App\Models\PointEntry;
use Tests\LearningTestCase;

class RewardsTest extends LearningTestCase
{
    public function test_repeating_work_keeps_the_best_score_only(): void
    {
        $this->questions(5, $this->lesson);
        $this->actingAs($this->student(), 'sanctum');

        foreach ([[1, 1, 1, 0, 0], [1, 1, 1, 1, 1], [0, 0, 0, 0, 0]] as $answers) {
            $this->submit($this->startQuiz()['id'], $answers);
        }
        $this->putJson("/api/student/lessons/{$this->lesson->id}")->assertNoContent();
        $this->putJson("/api/student/lessons/{$this->lesson->id}")->assertNoContent();

        $this->postJson('/api/student/progress')->assertJsonPath('points', 15)
            ->assertJsonPath('badges.perfect', true)->assertJsonPath('badges.first_quiz', true)->assertJsonPath('badges.exams_3', false);
        $this->deleteJson("/api/student/lessons/{$this->lesson->id}")->assertNoContent();
        $this->postJson('/api/student/progress')->assertJsonPath('points', 10)->assertJsonPath('completed', []);
        $this->putJson("/api/student/lessons/{$this->lesson(['is_locked' => true])->id}")->assertNotFound();
    }

    public function test_daily_question_is_answered_once_a_day(): void
    {
        $this->questions(3);
        $question = $this->getJson('/api/student/daily')->assertOk()->assertJsonMissingPath('question.correct')->json('question');
        $this->postJson('/api/student/daily', ['question_id' => $question['id'], 'answer' => 1])->assertUnauthorized();

        $this->actingAs($this->student(), 'sanctum');
        $this->postJson('/api/student/daily', ['question_id' => 999, 'answer' => 1])->assertConflict();
        $this->postJson('/api/student/daily', ['question_id' => $question['id'], 'answer' => 0])->assertJsonPath('question.correct', 1);
        $this->postJson('/api/student/daily', ['question_id' => $question['id'], 'answer' => 1])->assertJsonPath('answer', 0);
        $this->getJson('/api/student/daily')->assertJsonPath('answer', 0);
        $this->postJson('/api/student/progress')->assertJsonPath('points', 2)->assertJsonPath('streak', 1);
    }

    public function test_a_week_of_daily_questions_earns_the_badge(): void
    {
        $this->questions(3);
        $this->actingAs($this->student(), 'sanctum');
        for ($day = 1; $day <= 7; $day++) {
            $id = $this->getJson('/api/student/daily')->json('question.id');
            $this->postJson('/api/student/daily', ['question_id' => $id, 'answer' => 1])->assertOk();
            $this->travel(1)->days();
        }
        $this->postJson('/api/student/progress')->assertJsonPath('streak', 7)->assertJsonPath('badges.daily_7', true)->assertJsonPath('points', 70);
        $this->travel(1)->days();
        $this->postJson('/api/student/progress')->assertJsonPath('streak', 0)->assertJsonPath('badges.daily_7', true);
    }

    public function test_daily_question_leaves_out_other_years_and_locked_lessons(): void
    {
        $this->questions(1, $this->lesson(['is_locked' => true]));
        $this->getJson('/api/student/daily')->assertJsonPath('question', null);
        $this->questions(1);
        $this->course->update(['grade' => 'sec_1']);
        $this->actingAs($this->student(), 'sanctum')->getJson('/api/student/daily')->assertJsonPath('question', null);
    }

    public function test_leaderboard_shows_first_names_of_those_who_agreed(): void
    {
        $me = $this->student('01000000001', 'منى أحمد');
        $hidden = $this->student('01000000002', 'سارة علي');
        $hidden->update(['on_leaderboard' => false]);
        $best = $this->student('01000000003', 'عمر حسن');
        $otherYear = $this->student('01000000004', 'علي', 'sec_1');
        $lastMonth = $this->student('01000000005', 'نور');
        foreach ([[$me, 5], [$hidden, 50], [$best, 20], [$otherYear, 90]] as [$student, $points]) {
            PointEntry::award($student, 'x', $points);
        }
        $this->travelTo('2026-12-20');
        PointEntry::award($lastMonth, 'x', 99);
        $this->travelTo('2027-01-10');

        $this->actingAs($me, 'sanctum')->getJson('/api/student/leaderboard')->assertExactJson([
            ['rank' => 1, 'name' => 'عمر', 'points' => 20, 'me' => false],
            ['rank' => 2, 'name' => 'منى', 'points' => 5, 'me' => true],
        ]);
    }
}
