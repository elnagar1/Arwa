<?php

namespace App\Support;

use App\Models\Attempt;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Course;
use App\Models\DailyAnswer;
use App\Models\Homework;
use App\Models\PointEntry;
use App\Models\StudyGroup;
use App\Models\User;
use App\Models\Video;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** What a student has done, worked out from their submitted attempts. */
class Progress
{
    /**
     * @param Collection<int, Attempt> $attempts submitted, oldest first
     * @param bool $showHidden whether to include results the student may not see yet
     */
    public function __construct(private Collection $attempts, private array $completed, private bool $showHidden = false)
    {
    }

    public static function ofUser(User $user, bool $showHidden = false): self
    {
        Attempt::closeExpired($user);

        return new self(
            Attempt::where('user_id', $user->id)->whereNotNull('submitted_at')->orderBy('submitted_at')->get(),
            $user->completions()->pluck('video_id')->all(),
            $showHidden
        );
    }

    /** For visitors, whose browser remembers the ids. */
    public static function ofGuest(array $attemptIds, array $videoIds): self
    {
        return new self(
            Attempt::whereIn('id', $attemptIds)->whereNull('user_id')->whereNotNull('submitted_at')->orderBy('submitted_at')->get(),
            $videoIds
        );
    }

    /** Questions whose latest answer was wrong, newest first, each with the answer given. */
    public function mistakes(): Collection
    {
        return $this->latestAnswers()->reject(fn (array $item) => $item['right'])->reverse()->values();
    }

    public function summary(): array
    {
        $courses = Course::where('is_published', true)->with('videos:id,course_id,title,title_en')->orderBy('sort_order')->get();
        $mistakes = $this->mistakes();

        return [
            'completed' => $this->completed,
            'courses' => $courses->filter(fn (Course $course) => $course->videos->isNotEmpty())->map(fn (Course $course) => [
                ...$course->only(['id', 'title', 'title_en']),
                'lessons' => $course->videos->count(),
                'done' => $course->videos->whereIn('id', $this->completed)->count(),
            ])->values(),
            'attempts' => $this->attempts->reverse()->take(30)->values()->map(fn (Attempt $attempt) => [
                ...$attempt->only(['id', 'type', 'title', 'title_en', 'total', 'submitted_at', 'results_hidden']),
                'score' => $this->canShow($attempt) ? $attempt->score : null,
                'passed' => $this->canShow($attempt) ? $attempt->passed() : null,
            ]),
            'topics' => $this->topics(),
            'mistakes_count' => $mistakes->count(),
            'mistakes' => $mistakes->take(50)->map(fn (array $item) => [...$item['question'], 'answer' => $item['answer']]),
        ];
    }

    /** The summary, plus everything that needs an account. */
    public function fullSummary(User $user): array
    {
        $days = DailyAnswer::where('user_id', $user->id)->orderBy('date')->get()->map(fn ($answer) => $answer->date->toDateString())->all();
        [$streak, $longest] = self::streaks($days);
        $points = (int) PointEntry::where('user_id', $user->id)->sum('points');
        $bookings = Booking::where('user_id', $user->id)->where('status', '!=', 'cancelled')->get(['id', 'study_group_id']);

        return [
            ...$this->summary(),
            'points' => $points,
            'streak' => $streak,
            'badges' => [
                'first_quiz' => $this->attempts->isNotEmpty(),
                'perfect' => $this->attempts->contains(fn (Attempt $attempt) => !$attempt->results_hidden && $attempt->total >= 5 && $attempt->score === $attempt->total),
                'lessons_10' => count($this->completed) >= 10,
                'exams_3' => $this->attempts->where('type', 'exam')->pluck('exam_id')->filter()->unique()->count() >= 3,
                'daily_7' => $longest >= 7,
                'points_200' => $points >= 200,
            ],
            'homework' => Homework::whereIn('study_group_id', $bookings->pluck('study_group_id'))->orderByDesc('due_date')->limit(30)->get()
                ->map(fn (Homework $homework) => [
                    ...$homework->only(['id', 'title', 'video_id', 'exam_id']),
                    'due_date' => $homework->due_date->toDateString(),
                    'status' => $homework->statusFor($this->attempts),
                ]),
            'attendance' => Attendance::whereIn('booking_id', $bookings->pluck('id'))->orderByDesc('date')->limit(60)->get()
                ->map(fn (Attendance $item) => ['date' => $item->date->toDateString(), 'status' => $item->status]),
        ];
    }

    /** How well each lesson's questions were answered, weakest first. */
    private function topics(): array
    {
        $byVideo = $this->latestAnswers()->filter(fn (array $item) => $item['question']['video_id'])->groupBy('question.video_id');
        $videos = Video::whereIn('id', $byVideo->keys())->get(['id', 'course_id', 'title', 'title_en'])->keyBy('id');

        return $byVideo->filter(fn ($items, $id) => $videos->has($id))->map(fn (Collection $items, $id) => [
            ...$videos[$id]->only(['id', 'course_id', 'title', 'title_en']),
            'right' => $items->where('right', true)->count(),
            'total' => $items->count(),
        ])->sortBy(fn (array $topic) => $topic['right'] / $topic['total'])->values()->all();
    }

    private function canShow(Attempt $attempt): bool
    {
        return $this->showHidden || !$attempt->results_hidden;
    }

    /** The last answer to every question, in the order they were given. */
    private function latestAnswers(): Collection
    {
        $latest = [];
        foreach ($this->attempts->filter($this->canShow(...)) as $attempt) {
            foreach ($attempt->results() as $index => $right) {
                $question = $attempt->questions[$index];
                unset($latest[$question['id']]); // moves it to the end
                $latest[$question['id']] = ['question' => $question, 'answer' => $attempt->answers[$index] ?? null, 'right' => $right];
            }
        }

        return collect(array_values($latest));
    }

    /** @return array{int, int} the run of days still going, and the longest ever */
    private static function streaks(array $days): array
    {
        $run = $longest = 0;
        $previous = null;
        foreach ($days as $day) {
            $run = $previous && CarbonImmutable::parse($previous)->addDay()->toDateString() === $day ? $run + 1 : 1;
            $longest = max($longest, $run);
            $previous = $day;
        }
        // Today's question may still be waiting, so yesterday keeps the run alive.
        $alive = $previous && $previous >= now(StudyGroup::TIMEZONE)->subDay()->toDateString();

        return [$alive ? $run : 0, $longest];
    }
}
