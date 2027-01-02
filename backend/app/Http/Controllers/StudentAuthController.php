<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\Booking;
use App\Models\LessonCompletion;
use App\Models\PointEntry;
use App\Models\User;
use App\Models\Video;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StudentAuthController extends Controller
{
    private const TOKEN_LIFETIME_DAYS = 30;

    public function register(Request $request)
    {
        $this->normalizePhones($request);
        $data = $request->validate([
            'phone' => [...Phone::RULE, Rule::unique('users', 'username')],
            'password' => 'required|string|min:8|max:72',
            'on_leaderboard' => 'boolean',
            ...$this->profileRules(),
        ]);

        // Set on purpose, not left to the column's default: this is a public form.
        $student = (new User)->forceFill([
            'name' => $data['name'],
            'username' => $data['phone'],
            'parent_phone' => $data['parent_phone'],
            'grade' => $data['grade'],
            'on_leaderboard' => $data['on_leaderboard'] ?? true,
            'password' => $data['password'],
            'role' => 'student',
        ]);
        $student->save();

        return response()->json($this->session($student), 201);
    }

    public function login(Request $request)
    {
        $this->normalizePhones($request);
        $data = $request->validate(['phone' => 'required|string', 'password' => 'required|string']);
        $student = User::where('username', $data['phone'])->where('role', 'student')->first();

        if (!$student || !Hash::check($data['password'], $student->password)) {
            return response()->json(['message' => 'Invalid phone or password'], 401);
        }

        return response()->json($this->session($student));
    }

    public function update(Request $request)
    {
        $this->normalizePhones($request);
        $student = $request->user();
        $student->update($request->validate(['on_leaderboard' => 'required|boolean', ...$this->profileRules()]));

        return response()->json($this->profile($student));
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate(['current' => 'required|string', 'password' => 'required|string|min:8|max:72']);
        $student = $request->user();
        if (!Hash::check($data['current'], $student->password)) {
            return response()->json(['code' => 'wrong_password'], 409);
        }
        $student->update(['password' => $data['password']]);
        $student->tokens()->whereKeyNot($student->currentAccessToken()->getKey())->delete(); // signs out other devices

        return response()->json(null, 204);
    }

    /** Moves what a visitor did before signing in to their account. */
    public function claim(Request $request)
    {
        $data = $request->validate(AttemptController::guestRules());
        $student = $request->user();

        $attempts = Attempt::whereIn('id', $data['attempt_ids'] ?? [])->whereNull('user_id')->get();
        foreach ($attempts as $attempt) {
            $attempt->update(['user_id' => $student->id]);
            if ($attempt->submitted_at) {
                PointEntry::awardAttempt($student, $attempt);
            }
        }
        foreach ($this->openLessons()->whereIn('id', $data['video_ids'] ?? [])->get() as $video) {
            $this->markComplete($student, $video);
        }

        return response()->json(null, 204);
    }

    public function completeLesson(Request $request, int $video)
    {
        $this->markComplete($request->user(), $this->openLessons()->findOrFail($video));

        return response()->json(null, 204);
    }

    public function undoLesson(Request $request, int $video)
    {
        $student = $request->user();
        $student->completions()->where('video_id', $video)->delete();
        $student->points()->where('key', "lesson:$video")->delete();

        return response()->json(null, 204);
    }

    private function openLessons()
    {
        return Video::where('is_locked', false)->whereRelation('course', 'is_published', true);
    }

    private function markComplete(User $student, Video $video): void
    {
        LessonCompletion::createOrFirst(['user_id' => $student->id, 'video_id' => $video->id]);
        PointEntry::award($student, "lesson:{$video->id}", PointEntry::LESSON);
    }

    private function profileRules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'parent_phone' => Phone::RULE,
            'grade' => ['required', Rule::in(Booking::GRADES)],
        ];
    }

    private function normalizePhones(Request $request): void
    {
        foreach (['phone', 'parent_phone'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => Phone::normalize($request->input($field))]);
            }
        }
    }

    private function session(User $student): array
    {
        $expiresAt = now()->addDays(self::TOKEN_LIFETIME_DAYS);

        return [
            'token' => $student->createToken('student', ['*'], $expiresAt)->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'student' => $this->profile($student),
        ];
    }

    private function profile(User $student): array
    {
        return [...$student->only(['name', 'parent_phone', 'grade', 'on_leaderboard']), 'phone' => $student->username];
    }
}
