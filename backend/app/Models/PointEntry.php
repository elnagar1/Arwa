<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointEntry extends Model
{
    public const LESSON = 5;
    public const PER_CORRECT_ANSWER = 2;
    public const DAILY_CORRECT = 10;
    public const DAILY_TRIED = 2;

    protected $fillable = ['user_id', 'key', 'points'];

    protected $casts = ['points' => 'integer'];

    /** Keeps the best result for each thing, so repeating a quiz can't pile up points. */
    public static function award(User $user, string $key, int $points): void
    {
        if ($points < 1) {
            return;
        }
        $entry = static::createOrFirst(['user_id' => $user->id, 'key' => $key], ['points' => $points]);
        if ($entry->points < $points) {
            $entry->update(['points' => $points]);
        }
    }

    public static function awardAttempt(User $user, Attempt $attempt): void
    {
        // The points would give the score away. They are added once the teacher shows the results.
        if ($attempt->results_hidden) {
            return;
        }
        $key = match (true) {
            $attempt->type === 'quiz' && $attempt->video_id !== null => "quiz:{$attempt->video_id}",
            $attempt->type === 'exam' && $attempt->exam_id !== null => "exam:{$attempt->exam_id}",
            default => null,
        };
        if ($key) {
            static::award($user, $key, $attempt->score * self::PER_CORRECT_ANSWER);
        }
    }
}
