<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\Booking;
use App\Models\User;
use App\Support\Progress;
use Illuminate\Support\Facades\DB;

/** The admin's view of student accounts. */
class StudentController extends Controller
{
    private const FIELDS = ['id', 'name', 'username', 'parent_phone', 'grade', 'created_at'];

    public function index()
    {
        Attempt::closeExpired();

        return response()->json(User::where('role', 'student')
            ->select(self::FIELDS)
            ->withSum('points', 'points')
            ->withCount(['completions', 'attempts' => fn ($query) => $query->whereNotNull('submitted_at')])
            ->withMax('attempts', 'submitted_at')
            ->orderBy('name')
            ->get());
    }

    public function show(int $student)
    {
        $student = $this->find($student);

        return response()->json([...$student->only(self::FIELDS), 'progress' => Progress::ofUser($student, showHidden: true)->fullSummary($student)]);
    }

    /** There are no emails or text messages to reset a password with, so the admin hands the student a new one. */
    public function resetPassword(int $student)
    {
        $student = $this->find($student);
        $password = (string) random_int(10_000_000, 99_999_999);
        $student->update(['password' => $password]);
        $student->tokens()->delete();

        return response()->json(['password' => $password]);
    }

    /** Deletes the account and its results. Bookings stay, as they belong to the group. */
    public function destroy(int $student)
    {
        $student = $this->find($student);
        DB::transaction(function () use ($student) {
            Booking::where('user_id', $student->id)->update(['user_id' => null]);
            $student->tokens()->delete();
            $student->delete();
        });

        return response()->json(null, 204);
    }

    private function find(int $id): User
    {
        return User::where('role', 'student')->findOrFail($id);
    }
}
