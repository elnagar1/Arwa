<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Attempt extends Model
{
    use HasUuids;

    /** Allows for a slow connection when the time runs out. */
    private const GRACE_SECONDS = 30;

    protected $fillable = [
        'user_id', 'video_id', 'exam_id', 'type', 'title', 'title_en', 'questions', 'answers', 'score', 'total', 'expires_at', 'submitted_at',
        'pass_percent', 'results_hidden',
    ];

    protected $casts = [
        'questions' => 'array',
        'answers' => 'array',
        'score' => 'integer',
        'total' => 'integer',
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
        'pass_percent' => 'integer',
        'results_hidden' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    /**
     * Submits timed-out attempts that were left open, with the answers saved in time. Only for exams
     * with limited attempts, where the student can't simply take it again.
     */
    public static function closeExpired(?User $student = null): void
    {
        $expired = static::whereNull('submitted_at')
            ->where('expires_at', '<', now()->subSeconds(self::GRACE_SECONDS))
            ->whereHas('exam', fn ($query) => $query->whereNotNull('max_attempts'))
            ->when($student, fn ($query) => $query->where('user_id', $student->id), fn ($query) => $query->whereNotNull('user_id'))
            ->pluck('id');

        foreach ($expired as $id) {
            DB::transaction(function () use ($id) {
                $attempt = static::lockForUpdate()->find($id);
                if ($attempt && !$attempt->submitted_at) {
                    $attempt->submitted_at = $attempt->expires_at;
                    $attempt->grade();
                    PointEntry::awardAttempt($attempt->user, $attempt);
                }
            });
        }
    }

    public function grade(): void
    {
        $this->score = count(array_filter($this->results()));
        $this->save();
    }

    /** Null when the exam has no pass mark. */
    public function passed(): ?bool
    {
        return $this->pass_percent && $this->submitted_at ? $this->score * 100 >= $this->pass_percent * $this->total : null;
    }

    public function isOpen(): bool
    {
        return !$this->submitted_at && (!$this->expires_at || $this->expires_at->addSeconds(self::GRACE_SECONDS)->isFuture());
    }

    /** One true or false per question. */
    public function results(): array
    {
        return array_map(
            fn (array $question, int $index) => ($this->answers[$index] ?? null) === $question['correct'],
            $this->questions,
            array_keys($this->questions)
        );
    }

    /** What the student may see: the right answers only appear after submitting, if the teacher shows them. */
    public function forStudent(): array
    {
        $details = [
            ...$this->only(['id', 'type', 'title', 'title_en', 'video_id', 'exam_id', 'total', 'submitted_at', 'results_hidden']),
            'can_retry' => $this->type !== 'exam' || ($this->exam && !$this->exam->blockedFor($this->user)),
        ];
        if ($this->submitted_at && $this->results_hidden) {
            return [...$details, 'score' => null, 'passed' => null, 'seconds_left' => null, 'answers' => [], 'questions' => []];
        }

        return [
            ...$details,
            ...$this->only(['answers', 'score']),
            'passed' => $this->passed(),
            'seconds_left' => $this->expires_at && !$this->submitted_at ? max(0, (int) now()->diffInSeconds($this->expires_at)) : null,
            'questions' => $this->submitted_at ? $this->questions : array_map(Question::withoutAnswer(...), $this->questions),
        ];
    }
}
