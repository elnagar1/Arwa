<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\LearningTestCase;

class StudentAccountTest extends LearningTestCase
{
    private const FORM = ['name' => 'منى أحمد', 'phone' => '+20 ١٠١ ٢٣٤ ٥٦٧٨', 'parent_phone' => '01112345678', 'grade' => 'sec_2', 'password' => 'password1'];

    public function test_student_registers_signs_in_and_out(): void
    {
        $this->postJson('/api/student/register', [...self::FORM, 'role' => 'admin'])->assertCreated()->assertJsonPath('student.phone', '01012345678');
        $this->assertTrue(User::where('username', '01012345678')->first()->isStudent());
        $this->postJson('/api/student/register', self::FORM)->assertJsonValidationErrors(['phone']);

        $this->postJson('/api/student/login', ['phone' => '01012345678', 'password' => 'nope'])->assertUnauthorized();
        $token = $this->postJson('/api/student/login', ['phone' => '01012345678', 'password' => 'password1'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/students')->assertForbidden();
        $this->postJson('/api/student/logout')->assertNoContent();
        $this->asVisitor()->getJson('/api/student/leaderboard')->assertUnauthorized();
        // An ended session isn't mistaken for a visitor.
        $this->postJson('/api/student/progress')->assertUnauthorized();
    }

    public function test_admin_cannot_use_the_student_login(): void
    {
        $this->asAdmin()->getJson('/api/student/leaderboard')->assertForbidden();
        $this->asVisitor()->postJson('/api/student/login', ['phone' => 'admin', 'password' => 'admin'])->assertUnauthorized();
    }

    public function test_wrong_passwords_are_limited_per_number(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/student/login', ['phone' => '01012345678', 'password' => 'x'])->assertUnauthorized();
        }
        $this->postJson('/api/student/login', ['phone' => '+201012345678', 'password' => 'x'])->assertTooManyRequests();
        $this->postJson('/api/student/login', ['phone' => '01112345678', 'password' => 'x'])->assertUnauthorized();
    }

    public function test_work_done_as_a_visitor_moves_to_the_account_once(): void
    {
        $this->questions(2, $this->lesson);
        $quiz = $this->startQuiz();
        $this->submit($quiz['id'], [1, 1]);
        $ids = ['attempt_ids' => [$quiz['id']], 'video_ids' => [$this->lesson->id, 999]];

        $this->actingAs($this->student(), 'sanctum')->postJson('/api/student/claim', $ids)->assertNoContent();
        $this->postJson('/api/student/progress')
            ->assertJsonCount(1, 'attempts')->assertJsonPath('completed', [$this->lesson->id])->assertJsonPath('points', 9);

        $this->actingAs($this->student('01212345678'), 'sanctum')->postJson('/api/student/claim', ['attempt_ids' => [$quiz['id']]]);
        $this->postJson('/api/student/progress')->assertJsonCount(0, 'attempts');
        // Neither another student nor a visitor can open it any more.
        $this->getJson("/api/student/attempts/{$quiz['id']}")->assertNotFound();
        $this->asVisitor()->getJson("/api/student/attempts/{$quiz['id']}")->assertNotFound();
        $this->postJson('/api/student/progress', ['attempt_ids' => [$quiz['id']]])->assertJsonCount(0, 'attempts');
    }

    public function test_student_edits_their_details_and_password(): void
    {
        $student = $this->student();
        $token = $student->createToken('student')->plainTextToken;
        $other = $student->createToken('student');
        $this->withToken($token);

        $this->putJson('/api/student/me', ['name' => 'منى علي', 'parent_phone' => '01512345678', 'grade' => 'sec_3', 'on_leaderboard' => false, 'username' => 'x'])
            ->assertJson(['name' => 'منى علي', 'phone' => '01012345678', 'grade' => 'sec_3', 'on_leaderboard' => false]);
        $this->putJson('/api/student/password', ['current' => 'wrong', 'password' => 'password2'])->assertConflict();
        $this->putJson('/api/student/password', ['current' => 'password1', 'password' => 'password2'])->assertNoContent();
        $this->assertNull($other->accessToken->fresh());
        $this->postJson('/api/student/login', ['phone' => '01012345678', 'password' => 'password2'])->assertOk();
    }

    public function test_admin_resets_a_password_and_deletes_an_account(): void
    {
        $student = $this->student();
        $student->createToken('student');
        $admin = $this->asAdmin();

        $admin->getJson('/api/students')->assertJsonCount(1)->assertJsonPath('0.username', '01012345678')->assertJsonMissingPath('0.password');
        $password = $admin->postJson("/api/students/{$student->id}/password")->assertOk()->json('password');
        $this->assertSame(0, $student->tokens()->count());
        $this->postJson('/api/student/login', ['phone' => '01012345678', 'password' => $password])->assertOk();

        $adminId = User::where('role', 'admin')->value('id');
        $admin->deleteJson("/api/students/$adminId")->assertNotFound();
        $admin->deleteJson("/api/students/{$student->id}")->assertNoContent();
        $this->assertNull($student->fresh());
    }
}
