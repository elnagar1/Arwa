<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class StudyGroup extends Model
{
    /** Session days and times are written in the teacher's local time. */
    public const TIMEZONE = 'Africa/Cairo';

    protected $fillable = [
        'name',
        'name_en',
        'details',
        'details_en',
        'schedule',
        'start_date',
        'end_date',
        'capacity',
        'is_active',
    ];

    protected $casts = [
        'schedule' => 'array',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function homeworks()
    {
        return $this->hasMany(Homework::class);
    }

    /** Bookings that hold a seat. */
    public function activeBookings()
    {
        return $this->bookings()->where('status', '!=', 'cancelled');
    }

    /** Start time of the group's session on that date, or null when there is none left to attend. */
    public function sessionStart(string $date): ?string
    {
        if ($date < $this->start_date->toDateString() || ($this->end_date && $date > $this->end_date->toDateString())) {
            return null;
        }

        $day = CarbonImmutable::parse($date)->dayOfWeek;
        $start = collect($this->schedule)->firstWhere('day', $day)['start'] ?? null;

        return $start && CarbonImmutable::parse("$date $start", self::TIMEZONE)->isFuture() ? $start : null;
    }
}
