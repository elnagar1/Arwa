<?php

namespace App\Http\Controllers;

use App\Models\Video;
use Illuminate\Http\Request;

class VideoController extends Controller
{
    /**
     * Lessons of the published courses, or every lesson for the admin (?admin=1).
     */
    public function index(Request $request)
    {
        $videos = Video::with('course')->orderBy('sort_order')->orderBy('id');

        if ($request->has('admin')) {
            abort_unless($this->isAdmin($request), 401);

            return response()->json($videos->withCount('questions')->get());
        }

        return response()->json(
            $videos->whereRelation('course', 'is_published', true)->get()->each->forVisitors()
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'title' => 'required|string|max:255',
            'title_en' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'description_en' => 'nullable|string',
            'youtube_url' => 'required|url',
            'notes_url' => 'nullable|url',
            'quiz_url' => 'nullable|url',
            'available_from' => 'nullable|date',
            'available_until' => 'nullable|date',
            'is_locked' => 'nullable|boolean',
            'is_free' => 'boolean',
            'section' => 'nullable|string|max:255',
            'section_en' => 'nullable|string|max:255',
        ]);
        
        $video = Video::create([
            ...$validated,
            'sort_order' => Video::where('course_id', $validated['course_id'])->max('sort_order') + 1,
        ]);
        return response()->json($video, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Video $video)
    {
        if (!$this->isAdmin($request)) {
            abort_unless($video->course->is_published, 404);
            $video->forVisitors();
        }
        return response()->json($video->load('course'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Video $video)
    {
        $validated = $request->validate([
            'course_id' => 'exists:courses,id',
            'title' => 'string|max:255',
            'title_en' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'description_en' => 'nullable|string',
            'youtube_url' => 'url',
            'notes_url' => 'nullable|url',
            'quiz_url' => 'nullable|url',
            'available_from' => 'nullable|date',
            'available_until' => 'nullable|date',
            'is_locked' => 'nullable|boolean',
            'is_free' => 'boolean',
            'section' => 'nullable|string|max:255',
            'section_en' => 'nullable|string|max:255',
        ]);

        $video->update($validated);
        if ($video->wasChanged('course_id')) {
            $video->questions()->update(['course_id' => $video->course_id]);
        }
        return response()->json($video);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Video $video)
    {
        $video->delete();
        return response()->json(null, 204);
    }
}
