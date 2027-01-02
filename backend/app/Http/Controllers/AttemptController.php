<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\PointEntry;
use App\Models\Question;
use App\Models\User;
use App\Models\Video;
use App\Support\Progress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Quizzes and exams. They work without an account: then the attempt's id is the key to it. */
class AttemptController extends Controller
{
    private const QUIZ_QUESTIONS = 10;
    private const MISTAKE_QUESTIONS = 20;
    private const KEEP_GUEST_ATTEMPTS_DAYS = 60;

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:quiz,exam,mistakes',
            'video_id' => 'required_if:type,quiz|integer',
            'exam_id' => 'required_if:type,exam|integer',
            ...self::guestRules(),
        ]);

        Attempt::whereNull('user_id')->where('created_at', '<', now()->subDays(self::KEEP_GUEST_ATTEMPTS_DAYS))->delete();

        return $data['type'] === 'exam' ? $this->startExam($request, $data['exam_id']) : $this->create($request, $data['type'], match ($data['type']) {
            'quiz' => $this->quiz($data['video_id']),
            'mistakes' => $this->mistakes($request, $data),
        });
    }

    private function startExam(Request $request, int $id)
    {
        $exam = Exam::where('is_published', true)->whereRelation('course', 'is_published', true)->findOrFail($id);
        $student = $this->student($request);

        return DB::transaction(function () use ($request, $exam, $student) {
            // One start at a time per student, so two quick clicks can't get past the limit.
            if ($student) {
                User::lockForUpdate()->find($student->id);
            }
            if ($unfinished = $exam->unfinishedAttempt($student)) {
                return response()->json($unfinished->forStudent());
            }
            if ($code = $exam->blockedFor($student)) {
                return response()->json(['code' => $code], 409);
            }

            return $this->create($request, 'exam', $this->exam($exam));
        });
    }

    private function create(Request $request, string $type, array $content)
    {
        [$questions, $details] = $content;
        if ($questions->isEmpty()) {
            return response()->json(['code' => 'no_questions'], 409);
        }

        $attempt = Attempt::create([
            ...$details,
            'type' => $type,
            'user_id' => $this->student($request)?->id,
            'questions' => $questions->map->snapshot()->values()->all(),
            'answers' => array_fill(0, $questions->count(), null),
            'total' => $questions->count(),
        ]);

        return response()->json($attempt->refresh()->forStudent(), 201);
    }

    public function show(Request $request, Attempt $attempt)
    {
        $this->authorizeAttempt($request, $attempt);

        return response()->json($attempt->forStudent());
    }

    /** Saves the answers so far, so they still count if the time runs out. */
    public function update(Request $request, Attempt $attempt)
    {
        $this->authorizeAttempt($request, $attempt);
        $answers = $this->answers($request, $attempt);

        $saved = DB::transaction(function () use ($attempt, $answers) {
            $attempt = Attempt::lockForUpdate()->find($attempt->id);

            return $attempt->isOpen() && $attempt->update(['answers' => $answers]);
        });

        return $saved ? response()->json(null, 204) : response()->json(['code' => 'closed'], 409);
    }

    public function submit(Request $request, Attempt $attempt)
    {
        $this->authorizeAttempt($request, $attempt);
        $answers = $this->answers($request, $attempt);

        $attempt = DB::transaction(function () use ($attempt, $answers) {
            $attempt = Attempt::lockForUpdate()->find($attempt->id);
            if (!$attempt->submitted_at) {
                // After the time is up, only the answers saved before then count.
                if ($attempt->isOpen()) {
                    $attempt->answers = $answers;
                }
                $attempt->submitted_at = now();
                $attempt->grade();
            }

            return $attempt;
        });
        if ($student = $this->student($request)) {
            PointEntry::awardAttempt($student, $attempt);
        }

        return response()->json($attempt->forStudent());
    }

    /** The progress page's data, for students and visitors alike. */
    public function progress(Request $request)
    {
        $data = $request->validate(self::guestRules());
        $student = $this->student($request);

        return response()->json($student
            ? Progress::ofUser($student)->fullSummary($student)
            : Progress::ofGuest($data['attempt_ids'] ?? [], $data['video_ids'] ?? [])->summary());
    }

    /** What a visitor's browser remembers about them. */
    public static function guestRules(): array
    {
        return [
            'attempt_ids' => 'array|max:200',
            'attempt_ids.*' => 'uuid',
            'video_ids' => 'array|max:500',
            'video_ids.*' => 'integer',
        ];
    }

    private function quiz(int $videoId): array
    {
        $video = Video::where('is_locked', false)->whereRelation('course', 'is_published', true)->findOrFail($videoId);

        return [
            $video->questions()->inRandomOrder()->limit(self::QUIZ_QUESTIONS)->get(),
            ['video_id' => $video->id, 'title' => $video->title, 'title_en' => $video->title_en],
        ];
    }

    private function exam(Exam $exam): array
    {
        return [
            $exam->course->questions()->inRandomOrder()->limit($exam->question_count)->get(),
            [
                'exam_id' => $exam->id, 'title' => $exam->title, 'title_en' => $exam->title_en,
                'expires_at' => now()->addMinutes($exam->duration_minutes),
                'pass_percent' => $exam->pass_percent, 'results_hidden' => !$exam->show_results,
            ],
        ];
    }

    private function mistakes(Request $request, array $data): array
    {
        $student = $this->student($request);
        $progress = $student ? Progress::ofUser($student) : Progress::ofGuest($data['attempt_ids'] ?? [], []);
        $ids = $progress->mistakes()->pluck('question.id');

        // Asked again as they are now, leaving out deleted ones.
        return [Question::whereIn('id', $ids)->inRandomOrder()->limit(self::MISTAKE_QUESTIONS)->get(), []];
    }

    private function answers(Request $request, Attempt $attempt): array
    {
        $answers = $request->validate([
            'answers' => "present|array|list|size:{$attempt->total}",
            'answers.*' => 'nullable|integer|between:0,5',
        ])['answers'];

        return array_map(fn ($answer) => $answer === null ? null : (int) $answer, $answers);
    }

    private function authorizeAttempt(Request $request, Attempt $attempt): void
    {
        abort_unless($attempt->user_id === null || $attempt->user_id === $this->student($request)?->id, 404);
    }
}
