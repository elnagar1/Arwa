<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    public const GRADES = ['prep_1', 'prep_2', 'prep_3', 'sec_1', 'sec_2', 'sec_3', 'other'];

    protected $fillable = [
        'user_id',
        'study_group_id',
        'date',
        'time',
        'status',
        'student_name',
        'student_phone',
        'parent_phone',
        'grade',
        'school',
        'notes',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
    ];

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** The student account with the same number, which may or may not be theirs: numbers aren't verified. */
    public function matchingAccount()
    {
        return $this->belongsTo(User::class, 'student_phone', 'username')->where('role', 'student');
    }

    public function group()
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }
}
