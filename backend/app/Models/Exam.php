<?php

namespace App\Models;

use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    protected $fillable = [
        'course_id', 'title', 'title_en', 'duration_minutes', 'question_count', 'is_published',
        'max_attempts', 'available_from', 'available_until', 'pass_percent', 'show_results',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'question_count' => 'integer',
        'is_published' => 'boolean',
        'max_attempts' => 'integer',
        'available_from' => 'datetime',
        'available_until' => 'datetime',
        'pass_percent' => 'integer',
        'show_results' => 'boolean',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function attempts()
    {
        return $this->hasMany(Attempt::class);
    }

    /** Why a new attempt can't be started now, or null if it can. */
    public function blockedFor(?User $student): ?string
    {
        return match (true) {
            $this->available_from && !LocalTime::isPast($this->available_from) => 'not_open',
            $this->available_until && LocalTime::isPast($this->available_until) => 'closed',
            !$this->max_attempts => null,
            // A visitor could clear the browser and start over.
            !$student => 'login_required',
            $this->attemptsUsed($student) >= $this->max_attempts => 'no_attempts_left',
            default => null,
        };
    }

    /** Started attempts count, so nobody can look at the questions and begin again. */
    public function attemptsUsed(User $student): int
    {
        return $this->attempts()->where('user_id', $student->id)->count();
    }

    /** When attempts are limited, a student who left the page goes back to the one they started. */
    public function unfinishedAttempt(?User $student): ?Attempt
    {
        return $student && $this->max_attempts
            ? $this->attempts()->where('user_id', $student->id)->whereNull('submitted_at')->where('expires_at', '>', now())->first()
            : null;
    }
}
