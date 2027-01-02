<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Image extends Model
{
    use HasUuids;

    protected $fillable = ['mime', 'data'];

    /** The path stored in settings and courses. It has no host, so it survives a change of domain. */
    public function path(): string
    {
        return "/api/images/{$this->id}";
    }

    /** Drops replaced images. Recent ones stay: they may be uploaded but not saved yet. */
    public static function deleteUnused(): void
    {
        // Postgres refuses to compare a UUID column with anything else, so other values are left out.
        $used = Setting::pluck('value')
            ->concat(Course::whereNotNull('image_url')->pluck('image_url'))
            ->map(fn (?string $value) => basename((string) $value))
            ->filter(fn (string $id) => Str::isUuid($id));

        static::where('created_at', '<', now()->subDay())->whereNotIn('id', $used)->delete();
    }
}
