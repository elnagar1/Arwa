<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\PointEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamController extends Controller
{
    /**
     * Exams students can take, or every exam for the admin (?admin=1).
     */
    public function index(Request $request)
    {
        $exams = Exam::with(['course' => fn ($query) => $query->select('id', 'title', 'title_en', 'grade')->withCount('questions')])->orderBy('id');

        if ($request->has('admin')) {
            abort_unless($this->isAdmin($request), 401);

            return response()->json($exams->get());
        }

        $student = $this->student($request);

        return response()->json($exams->where('is_published', true)
            ->whereHas('course', fn ($query) => $query->where('is_published', true)->has('questions'))
            ->get()
            ->map(fn (Exam $exam) => [
                ...$exam->toArray(),
                // An exam never has more questions than its course.
                'question_count' => min($exam->question_count, $exam->course->questions_count),
                'blocked' => $exam->blockedFor($student),
                'unfinished' => (bool) $exam->unfinishedAttempt($student),
                'attempts_left' => $student && $exam->max_attempts ? max(0, $exam->max_attempts - $exam->attemptsUsed($student)) : null,
            ]));
    }

    public function store(Request $request)
    {
        return response()->json(Exam::create($this->validated($request)), 201);
    }

    public function update(Request $request, Exam $exam)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($exam, $data) {
            $exam->update($data);
            // Earlier attempts follow the new settings.
            $exam->attempts()->update(['pass_percent' => $exam->pass_percent, 'results_hidden' => !$exam->show_results]);
            if ($exam->wasChanged('show_results') && $exam->show_results) {
                foreach ($exam->attempts()->whereNotNull(['user_id', 'submitted_at'])->with('user')->get() as $attempt) {
                    PointEntry::awardAttempt($attempt->user, $attempt);
                }
            }
        });

        return response()->json($exam);
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'course_id' => 'required|integer|exists:courses,id',
            'title' => 'required|string|max:255',
            'title_en' => 'nullable|string|max:255',
            'duration_minutes' => 'required|integer|between:1,300',
            'question_count' => 'required|integer|between:1,100',
            'is_published' => 'boolean',
            'max_attempts' => 'nullable|integer|between:1,20',
            'available_from' => 'nullable|date',
            'available_until' => ['nullable', 'date', ...($request->input('available_from') ? ['after:available_from'] : [])],
            'pass_percent' => 'nullable|integer|between:1,100',
            'show_results' => 'boolean',
        ]);
    }
}
