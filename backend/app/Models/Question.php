<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = [
        'course_id', 'video_id', 'text', 'text_en', 'options', 'options_en', 'correct', 'explanation', 'explanation_en', 'difficulty',
    ];

    protected $casts = ['options' => 'array', 'options_en' => 'array', 'correct' => 'integer'];

    public function video()
    {
        return $this->belongsTo(Video::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /** The copy kept with an attempt. */
    public function snapshot(): array
    {
        return $this->only([
            'id', 'video_id', 'text', 'text_en', 'options', 'options_en', 'correct', 'explanation', 'explanation_en',
        ]);
    }

    /** A snapshot without the answer, safe to send before it has been answered. */
    public static function withoutAnswer(array $snapshot): array
    {
        return array_diff_key($snapshot, array_flip(['correct', 'explanation', 'explanation_en']));
    }
}
