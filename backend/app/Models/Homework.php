<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Homework extends Model
{
    protected $table = 'homeworks';

    protected $fillable = ['study_group_id', 'title', 'video_id', 'exam_id', 'due_date'];

    protected $casts = ['due_date' => 'date:Y-m-d'];

    public function video()
    {
        return $this->belongsTo(Video::class);
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    /** done, late, missing or pending, from one student's submitted attempts. Attempts from before it was set don't count. */
    public function statusFor(Collection $attempts): string
    {
        $first = $attempts
            ->filter(fn (Attempt $attempt) => $attempt->submitted_at >= $this->created_at && ($this->exam_id
                ? $attempt->exam_id === $this->exam_id
                : $attempt->type === 'quiz' && $attempt->video_id === $this->video_id))
            ->min('submitted_at');
        $due = $this->due_date->toDateString();

        if ($first) {
            return $first->copy()->setTimezone(StudyGroup::TIMEZONE)->toDateString() <= $due ? 'done' : 'late';
        }

        return now(StudyGroup::TIMEZONE)->toDateString() > $due ? 'missing' : 'pending';
    }
}
