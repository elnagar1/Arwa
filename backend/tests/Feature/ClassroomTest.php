<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\StudyGroup;
use App\Models\User;
use Tests\LearningTestCase;

class ClassroomTest extends LearningTestCase
{
    private StudyGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->group = StudyGroup::create([
            'name' => 'مجموعة', 'schedule' => [['day' => 6, 'start' => '16:00', 'end' => '18:00']], 'start_date' => '2027-01-01', 'capacity' => 20,
        ]);
    }

    private function booking(?User $user = null, array $fields = []): Booking
    {
        return Booking::create([
            'study_group_id' => $this->group->id, 'user_id' => $user?->id, 'date' => '2027-01-02', 'time' => '16:00',
            'student_name' => $user->name ?? 'بدون حساب', 'student_phone' => '01012345678', 'parent_phone' => '01112345678', 'grade' => 'sec_2', 'school' => 'x',
            ...$fields,
        ]);
    }

    public function test_attendance_is_saved_changed_and_seen_by_the_student(): void
    {
        $student = $this->student();
        $booking = $this->booking($student);
        $this->booking(null, ['status' => 'cancelled']);
        $url = "/api/groups/{$this->group->id}/attendance";
        $this->asAdmin();

        $this->getJson("$url?date=2027-01-09")->assertJsonCount(1)->assertJsonPath('0.status', null);
        foreach (['absent', 'late'] as $status) {
            $this->putJson($url, ['date' => '2027-01-09', 'records' => [['booking_id' => $booking->id, 'status' => $status]]])->assertNoContent();
            $this->getJson("$url?date=2027-01-09")->assertJsonPath('0.status', $status);
        }
        $this->putJson($url, ['date' => '2027-01-20', 'records' => []])->assertJsonValidationErrors(['date']);
        $this->putJson($url, ['date' => '2027-01-09', 'records' => [['booking_id' => 999, 'status' => 'late']]])->assertJsonValidationErrors(['records.0.booking_id']);

        $this->actingAs($student, 'sanctum')->postJson('/api/student/progress')->assertJsonPath('attendance', [['date' => '2027-01-09', 'status' => 'late']]);
        $this->getJson("$url?date=2027-01-09")->assertForbidden();
    }

    public function test_homework_follows_quiz_results(): void
    {
        $this->questions(2, $this->lesson);
        [$early, $late, $never] = [$this->student('01000000001'), $this->student('01000000002'), $this->student('01000000003')];
        foreach ([$early, $late, $never, null] as $user) {
            $this->booking($user);
        }
        // Work from before the homework was set doesn't count.
        $this->actingAs($never, 'sanctum');
        $this->submit($this->startQuiz()['id'], [1, 1]);
        $this->travel(1)->hours();

        $url = "/api/groups/{$this->group->id}/homework";
        $homework = ['title' => 'واجب', 'video_id' => $this->lesson->id, 'due_date' => '2027-01-11'];
        $this->asAdmin()->postJson($url, $homework)->assertCreated();
        $this->postJson($url, [...$homework, 'video_id' => $this->lesson()->id])->assertConflict();
        $this->postJson($url, ['title' => 'x', 'due_date' => '2027-01-11'])->assertJsonValidationErrors(['video_id']);

        $this->actingAs($never, 'sanctum')->postJson('/api/student/progress')->assertJsonPath('homework.0.status', 'pending');
        $this->travel(1)->hours();
        $this->actingAs($early, 'sanctum');
        $this->submit($this->startQuiz()['id'], [0, 0]);
        $this->travelTo('2027-01-11 22:30:00'); // 00:30 on the 12th in Cairo
        $this->actingAs($late, 'sanctum');
        $this->submit($this->startQuiz()['id'], [1, 1]);

        $students = $this->asAdmin()->getJson($url)->json('0.students');
        $this->assertEqualsCanonicalizing(['done', 'late', 'missing', 'no_account'], array_column($students, 'status'));
        $this->actingAs($late, 'sanctum')->postJson('/api/student/progress')->assertJsonPath('homework.0.status', 'late');
    }

    public function test_only_the_admin_ties_an_old_booking_to_an_account(): void
    {
        $student = $this->student();
        $booking = $this->booking(); // same number as the account
        $this->actingAs($student, 'sanctum')->putJson("/api/bookings/{$booking->id}", ['user_id' => $student->id])->assertForbidden();

        $admin = $this->asAdmin();
        $admin->getJson('/api/bookings')->assertJsonPath('0.matching_account.id', $student->id)->assertJsonPath('0.user_id', null);
        $admin->putJson("/api/bookings/{$booking->id}", ['user_id' => User::where('role', 'admin')->value('id')])->assertJsonValidationErrors(['user_id']);
        $admin->putJson("/api/bookings/{$booking->id}", ['user_id' => $student->id])->assertOk();
        $this->assertSame($student->id, $booking->fresh()->user_id);

        $admin->deleteJson("/api/students/{$student->id}")->assertNoContent();
        $this->assertNull($booking->fresh()->user_id);
    }

    public function test_a_signed_in_students_booking_is_tied_to_them(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'sanctum')->postJson('/api/student/bookings', [
            'study_group_id' => $this->group->id, 'date' => '2027-01-16', 'student_name' => 'منى أحمد', 'student_phone' => '01012345678',
            'parent_phone' => '01112345678', 'grade' => 'sec_2', 'school' => 'x',
        ])->assertCreated();
        $this->assertSame($student->id, Booking::sole()->user_id);
    }
}
