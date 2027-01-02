<?php

namespace App\Support;

use App\Models\StudyGroup;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** For times the admin types as they read on a clock in Egypt, which are stored as typed. */
class LocalTime
{
    public static function isPast(CarbonInterface $time): bool
    {
        return CarbonImmutable::parse($time->format('Y-m-d H:i:s'), StudyGroup::TIMEZONE)->isPast();
    }
}
