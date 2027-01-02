<?php

namespace App\Models;

use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Model;

class Video extends Model
{
    protected $fillable = [
        'course_id',
        'title',
        'title_en',
        'description',
        'description_en',
        'section',
        'section_en',
        'youtube_url',
        'notes_url',
        'quiz_url',
        'available_from',
        'available_until',
        'is_locked',
        'is_free',
        'sort_order',
    ];

    protected $casts = [
        'available_from' => 'datetime',
        'available_until' => 'datetime',
        'is_locked' => 'boolean',
        'is_free' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function questions()
    {
        return $this->hasMany(Question::class);
    }

    /** Removes the links a visitor may not open, and says whether files are being held back by their dates. */
    public function forVisitors(): static
    {
        $closed = !$this->attachmentsAreOpen();
        $this->setAttribute('attachments_closed', $closed && !$this->is_locked && ($this->notes_url || $this->quiz_url));

        if ($this->is_locked) {
            $this->youtube_url = null;
        }
        if ($this->is_locked || $closed) {
            $this->notes_url = null;
            $this->quiz_url = null;
        }

        return $this;
    }

    private function attachmentsAreOpen(): bool
    {
        return (!$this->available_from || LocalTime::isPast($this->available_from))
            && (!$this->available_until || !LocalTime::isPast($this->available_until));
    }
}
