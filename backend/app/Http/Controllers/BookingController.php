<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\StudyGroup;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    /**
     * Display a listing of the resource, newest first.
     */
    public function index()
    {
        return response()->json(Booking::with(['group:id,name,name_en', 'matchingAccount:id,name,username'])->latest('id')->get());
    }

    /**
     * Book a seat in a group. Open to everyone; a signed-in student's booking is tied to their account.
     */
    public function store(Request $request)
    {
        $request->merge([
            'student_phone' => Phone::normalize($request->input('student_phone')),
            'parent_phone' => Phone::normalize($request->input('parent_phone')),
        ]);

        $validated = $request->validate([
            'study_group_id' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
            'student_name' => 'required|string|min:3|max:255',
            'student_phone' => Phone::RULE,
            'parent_phone' => Phone::RULE,
            'grade' => ['required', Rule::in(Booking::GRADES)],
            'school' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ]);

        $student = $this->student($request);

        return DB::transaction(function () use ($validated, $student) {
            // Locked so that two students can't both take the last seat.
            $group = StudyGroup::where('is_active', true)->lockForUpdate()->find($validated['study_group_id']);
            $time = $group?->sessionStart($validated['date']);

            $problem = match (true) {
                $time === null => 'unavailable',
                $group->activeBookings()
                    ->where('student_phone', $validated['student_phone'])
                    ->where('student_name', $validated['student_name'])
                    ->exists() => 'duplicate',
                $group->activeBookings()->count() >= $group->capacity => 'full',
                default => null,
            };
            if ($problem) {
                return response()->json(['code' => $problem], 409);
            }

            Booking::create([...$validated, 'time' => $time, 'user_id' => $student?->id]);

            return response()->json(['message' => 'Booking received'], 201);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => 'required_without:user_id|in:pending,confirmed,cancelled',
            // Lets that account see this booking's group, homework and attendance.
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'student')],
        ]);

        $booking->update($validated);
        return response()->json($booking);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Booking $booking)
    {
        $booking->delete();
        return response()->json(null, 204);
    }
}
