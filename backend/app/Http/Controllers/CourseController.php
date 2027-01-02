<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Course;
use App\Models\Image;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    /**
     * Published courses, or every course for the admin (?admin=1).
     */
    public function index(Request $request)
    {
        $courses = Course::withCount('videos')->orderBy('sort_order')->orderBy('id');

        if ($request->has('admin')) {
            abort_unless($this->isAdmin($request), 401);
        } else {
            $courses->where('is_published', true);
        }

        return response()->json($courses->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $course = Course::create([
            ...$this->validated($request, 'required'),
            'sort_order' => Course::max('sort_order') + 1,
        ]);

        return response()->json($course, 201);
    }

    /**
     * A course with its lessons. Only the admin can preview a hidden one.
     */
    public function show(Request $request, Course $course)
    {
        abort_unless($course->is_published || $this->isAdmin($request), 404);

        $course->load(['videos' => fn ($query) => $query->withCount('questions')])->videos->each->forVisitors();

        return response()->json($course);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Course $course)
    {
        $course->update($this->validated($request, 'sometimes|required'));
        Image::deleteUnused();

        return response()->json($course);
    }

    /**
     * Deleting a course would delete its lessons, questions and exams too, so it has to be emptied first.
     */
    public function destroy(Course $course)
    {
        if ($course->videos()->exists() || $course->questions()->exists() || $course->exams()->exists()) {
            return response()->json(['code' => 'has_videos'], 409);
        }
        $course->delete();
        Image::deleteUnused();

        return response()->json(null, 204);
    }

    /** Saves the order of the courses, given as a list of ids. */
    public function reorder(Request $request)
    {
        $this->saveOrder($request, Course::query());

        return response()->json(null, 204);
    }

    /** Saves the order of a course's lessons, given as a list of ids. */
    public function reorderVideos(Request $request, Course $course)
    {
        $this->saveOrder($request, $course->videos());

        return response()->json(null, 204);
    }

    private function saveOrder(Request $request, $items): void
    {
        $ids = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|distinct'])['ids'];

        DB::transaction(function () use ($ids, $items) {
            foreach ($ids as $index => $id) {
                (clone $items)->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });
    }

    private function validated(Request $request, string $title): array
    {
        return $request->validate([
            'title' => "$title|string|max:255",
            'title_en' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'description_en' => 'nullable|string',
            'grade' => ['nullable', Rule::in(Booking::GRADES)],
            'image_url' => ['nullable', 'string', 'regex:#^/api/images/[0-9a-f-]{36}$#'],
            'is_published' => 'boolean',
        ]);
    }
}
