<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    protected $fillable = ['title', 'title_en', 'description', 'description_en'];

    public function videos()
    {
        return $this->hasMany(Video::class);
    }
}
