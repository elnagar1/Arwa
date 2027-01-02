<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\StudyGroup;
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
        return response()->json(Booking::with('group:id,name,name_en')->latest('id')->get());
    }

    /**
     * Book a seat in a group. Open to students, who have no accounts.
     */
    public function store(Request $request)
    {
        $request->merge([
            'student_phone' => $this->normalizePhone($request->input('student_phone')),
            'parent_phone' => $this->normalizePhone($request->input('parent_phone')),
        ]);
        // An Egyptian mobile, or a foreign number with its country code.
        $phone = ['required', 'string', 'regex:/^(01[0125]\d{8}|\+\d{8,15})$/'];

        $validated = $request->validate([
            'study_group_id' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
            'student_name' => 'required|string|min:3|max:255',
            'student_phone' => $phone,
            'parent_phone' => $phone,
            'grade' => ['required', Rule::in(Booking::GRADES)],
            'school' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($validated) {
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

            Booking::create([...$validated, 'time' => $time]);

            return response()->json(['message' => 'Booking received'], 201);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,confirmed,cancelled',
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

    /** Accepts Arabic digits, spaces and +20, and stores Egyptian numbers as 01XXXXXXXXX. */
    private function normalizePhone(mixed $phone): mixed
    {
        if (!is_string($phone)) {
            return $phone;
        }
        $phone = strtr($phone, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));
        $phone = preg_replace('/[\s\-()]/', '', $phone);

        return preg_replace('/^(\+|00)?20(?=1\d{9}$)/', '0', $phone);
    }
}
