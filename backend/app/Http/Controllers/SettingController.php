<?php

namespace App\Http\Controllers;

use App\Models\Image;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SettingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $settings = Setting::all()->pluck('value', 'key');
        return response()->json($settings);
    }

    /**
     * Store or update multiple settings.
     */
    public function store(Request $request)
    {
        $data = $request->all();
        
        foreach ($data as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        $this->deleteUnusedImages();

        return response()->json(['message' => 'Settings updated successfully']);
    }

    /** Drops replaced images. Recent ones stay: they may be uploaded but not saved yet. */
    private function deleteUnusedImages(): void
    {
        // Postgres refuses to compare a UUID column with anything else, so other values are left out.
        $used = Setting::pluck('value')->map(fn (?string $value) => basename((string) $value))->filter(fn (string $id) => Str::isUuid($id));

        Image::where('created_at', '<', now()->subDay())->whereNotIn('id', $used)->delete();
    }
}
