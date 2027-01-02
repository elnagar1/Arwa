<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Homework;
use App\Models\StudyGroup;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Attendance and homework of a study group, for the admin. */
class ClassroomController extends Controller
{
    public function attendance(Request $request, StudyGroup $group)
    {
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];
        $bookings = $group->activeBookings()->with(['attendances' => fn ($query) => $query->whereDate('date', $date)])->orderBy('student_name')->get();

        return response()->json($bookings->map(fn (Booking $booking) => [
            ...$booking->only(['id', 'student_name', 'user_id']),
            'status' => $booking->attendances->first()?->status,
        ]));
    }

    public function saveAttendance(Request $request, StudyGroup $group)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(StudyGroup::TIMEZONE)->toDateString()],
            'records' => 'present|array',
            'records.*.booking_id' => ['required', 'distinct', Rule::exists('bookings', 'id')->where('study_group_id', $group->id)],
            'records.*.status' => ['nullable', Rule::in(Attendance::STATUSES)],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['records'] as $record) {
                Attendance::where('booking_id', $record['booking_id'])->whereDate('date', $data['date'])->delete();
                if ($record['status'] ?? null) {
                    Attendance::create(['booking_id' => $record['booking_id'], 'date' => $data['date'], 'status' => $record['status']]);
                }
            }
        });

        return response()->json(null, 204);
    }

    /** The group's homework, with where each student stands. Without an account there is nothing to track. */
    public function homework(StudyGroup $group)
    {
        Attempt::closeExpired();
        $homeworks = $group->homeworks()->with(['video:id,title,title_en', 'exam:id,title,title_en'])->orderByDesc('due_date')->orderByDesc('id')->get();
        $bookings = $group->activeBookings()->orderBy('student_name')->get(['id', 'student_name', 'user_id']);
        $attempts = Attempt::whereIn('user_id', $bookings->pluck('user_id')->filter())->whereNotNull('submitted_at')
            ->get(['id', 'user_id', 'type', 'video_id', 'exam_id', 'submitted_at'])->groupBy('user_id');

        return response()->json($homeworks->map(fn (Homework $homework) => [
            ...$homework->only(['id', 'title', 'video', 'exam']),
            'due_date' => $homework->due_date->toDateString(),
            'students' => $bookings->map(fn (Booking $booking) => [
                'name' => $booking->student_name,
                'status' => $booking->user_id ? $homework->statusFor($attempts->get($booking->user_id, collect())) : 'no_account',
            ]),
        ]));
    }

    public function storeHomework(Request $request, StudyGroup $group)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'video_id' => ['nullable', 'required_without:exam_id', 'prohibits:exam_id', 'integer'],
            'exam_id' => ['nullable', 'integer', Rule::exists('exams', 'id')->where('is_published', true)],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(StudyGroup::TIMEZONE)->toDateString()],
        ]);
        // Students must be able to open what they are asked to do.
        if (($data['video_id'] ?? null) && !Video::where('is_locked', false)->has('questions')->whereKey($data['video_id'])->exists()) {
            return response()->json(['code' => 'no_questions'], 409);
        }

        return response()->json($group->homeworks()->create($data), 201);
    }

    public function destroyHomework(Homework $homework)
    {
        $homework->delete();

        return response()->json(null, 204);
    }
}
