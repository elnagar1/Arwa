<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Image extends Model
{
    use HasUuids;

    protected $fillable = ['mime', 'data'];

    /** The path stored in settings. It has no host, so it survives a change of domain. */
    public function path(): string
    {
        return "/api/images/{$this->id}";
    }
}
