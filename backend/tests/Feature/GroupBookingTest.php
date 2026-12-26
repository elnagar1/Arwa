<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\StudyGroup;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GroupBookingTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP = [
        'name' => 'مجموعة السبت',
        'name_en' => 'Saturday group',
        'schedule' => [['day' => 6, 'start' => '16:00', 'end' => '18:00'], ['day' => 2, 'start' => '18:00', 'end' => '20:00']],
        'start_date' => '2027-01-01',
        'end_date' => '2027-01-31',
        'capacity' => 2,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // Saturday 2 January 2027, 15:00 in Cairo (UTC+2): an hour before that day's session.
        $this->travelTo('2027-01-02 13:00:00');
    }

    private function booking(array $changes = []): array
    {
        return [
            'study_group_id' => StudyGroup::first()?->id,
            'date' => '2027-01-02',
            'student_name' => 'منى أحمد',
            'student_phone' => '01012345678',
            'parent_phone' => '01112345678',
            'grade' => 'sec_2',
            'school' => 'مدرسة النيل',
            ...$changes,
        ];
    }

    private function actingAsAdmin(): static
    {
        $this->seed(AdminUserSeeder::class);

        return $this->actingAs(User::where('username', 'admin')->first(), 'sanctum');
    }

    public function test_a_booking_reaches_the_admin_and_can_be_confirmed(): void
    {
        StudyGroup::create(self::GROUP);

        $this->postJson('/api/bookings', $this->booking(['student_phone' => '+20 ١٠١ ٢٣٤ ٥٦٧٨', 'notes' => 'ملاحظة']))
            ->assertCreated();
        $this->getJson('/api/groups')->assertJsonPath('0.seats_left', 1)->assertJsonMissing(['student_name' => 'منى أحمد']);

        $id = $this->actingAsAdmin()->getJson('/api/bookings')->assertOk()->assertJson([[
            'student_name' => 'منى أحمد', 'student_phone' => '01012345678', 'parent_phone' => '01112345678',
            'grade' => 'sec_2', 'school' => 'مدرسة النيل', 'notes' => 'ملاحظة',
            'date' => '2027-01-02', 'status' => 'pending', 'group' => ['name' => 'مجموعة السبت'],
        ]])->json('0.id');
        $this->assertStringStartsWith('16:00', Booking::find($id)->time);

        $this->putJson("/api/bookings/$id", ['status' => 'confirmed'])->assertOk()->assertJsonPath('status', 'confirmed');
    }

    public function test_a_full_group_takes_nobody_until_a_booking_is_cancelled(): void
    {
        StudyGroup::create(self::GROUP);
        $this->postJson('/api/bookings', $this->booking())->assertCreated();
        $this->postJson('/api/bookings', $this->booking())->assertConflict()->assertJson(['code' => 'duplicate']);
        // A brother or sister may share the phone.
        $this->postJson('/api/bookings', $this->booking(['student_name' => 'علي أحمد']))->assertCreated();
        $this->postJson('/api/bookings', $this->booking(['student_name' => 'ليلى']))->assertConflict()->assertJson(['code' => 'full']);

        Booking::first()->update(['status' => 'cancelled']);
        $this->postJson('/api/bookings', $this->booking(['student_name' => 'ليلى']))->assertCreated();
    }

    #[TestWith(['2027-01-03'])] // no session on Sunday
    #[TestWith(['2026-12-29'])] // before the group starts
    #[TestWith(['2027-02-02'])] // after the group ends
    public function test_only_real_upcoming_sessions_can_be_booked(string $date): void
    {
        StudyGroup::create(self::GROUP);

        $this->postJson('/api/bookings', $this->booking(['date' => $date]))->assertConflict()->assertJson(['code' => 'unavailable']);
    }

    public function test_started_sessions_and_hidden_groups_cannot_be_booked(): void
    {
        $group = StudyGroup::create(self::GROUP);
        $this->travelTo('2027-01-02 14:00:01'); // 16:00:01 in Cairo
        $this->postJson('/api/bookings', $this->booking())->assertConflict()->assertJson(['code' => 'unavailable']);

        $group->update(['is_active' => false]);
        $this->postJson('/api/bookings', $this->booking(['date' => '2027-01-05']))->assertConflict();
        $this->getJson('/api/groups')->assertExactJson([]);
    }

    public function test_student_details_are_required_and_checked(): void
    {
        StudyGroup::create(self::GROUP);

        $this->postJson('/api/bookings', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['student_name', 'student_phone', 'parent_phone', 'grade', 'school', 'date']);
        $this->postJson('/api/bookings', $this->booking(['student_phone' => '0123', 'grade' => 'x']))->assertUnprocessable()
            ->assertJsonValidationErrors(['student_phone', 'grade'])->assertJsonMissingValidationErrors(['parent_phone']);
    }

    public function test_admin_manages_groups_but_cannot_delete_one_with_bookings(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/groups', self::GROUP)->assertCreated()->json('id');
        $this->putJson("/api/groups/$id", [...self::GROUP, 'capacity' => 5])->assertOk();
        $this->postJson('/api/bookings', $this->booking())->assertCreated();
        $this->getJson('/api/groups?admin=1')->assertJsonPath('0.capacity', 5)->assertJsonPath('0.active_bookings_count', 1);

        $this->deleteJson("/api/groups/$id")->assertConflict();
        Booking::query()->delete();
        $this->deleteJson("/api/groups/$id")->assertNoContent();
    }

    public function test_group_schedule_is_validated(): void
    {
        $slot = ['day' => 6, 'start' => '18:00', 'end' => '16:00'];

        $this->actingAsAdmin()->postJson('/api/groups', [...self::GROUP, 'schedule' => [$slot]])
            ->assertJsonValidationErrors(['schedule.0.end']);
        $this->postJson('/api/groups', [...self::GROUP, 'schedule' => [self::GROUP['schedule'][0], self::GROUP['schedule'][0]]])
            ->assertJsonValidationErrors(['schedule.1.day']);
        $this->postJson('/api/groups', [...self::GROUP, 'schedule' => []])->assertJsonValidationErrors(['schedule']);
    }

    public function test_booking_limit_counts_each_visitor_behind_the_proxy_separately(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->withHeader('X-Forwarded-For', '203.0.113.1')->postJson('/api/bookings', [])->assertUnprocessable();
        }
        $this->postJson('/api/bookings', [])->assertTooManyRequests();
        $this->withHeader('X-Forwarded-For', '203.0.113.2')->postJson('/api/bookings', [])->assertUnprocessable();
    }
}
