<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyAnswer extends Model
{
    protected $fillable = ['user_id', 'date', 'question', 'answer', 'is_correct'];

    protected $casts = ['date' => 'date:Y-m-d', 'question' => 'array', 'answer' => 'integer', 'is_correct' => 'boolean'];
}
