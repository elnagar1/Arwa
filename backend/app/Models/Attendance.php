<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    public const STATUSES = ['present', 'late', 'absent'];

    protected $fillable = ['booking_id', 'date', 'status'];

    protected $casts = ['date' => 'date:Y-m-d'];
}
