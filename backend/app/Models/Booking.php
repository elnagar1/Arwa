<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    public const GRADES = ['prep_1', 'prep_2', 'prep_3', 'sec_1', 'sec_2', 'sec_3', 'other'];

    protected $fillable = [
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

    public function group()
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }
}
