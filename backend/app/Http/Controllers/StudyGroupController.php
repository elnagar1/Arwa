<?php

namespace App\Http\Controllers;

use App\Models\StudyGroup;
use Illuminate\Http\Request;

class StudyGroupController extends Controller
{
    /**
     * Groups students can book, or every group for the admin (?admin=1).
     */
    public function index(Request $request)
    {
        $groups = StudyGroup::withCount('activeBookings')->orderBy('start_date')->orderBy('id');

        if ($request->has('admin')) {
            abort_unless((bool) $request->user('sanctum')?->isAdmin(), 401);

            return response()->json($groups->get());
        }

        $today = now(StudyGroup::TIMEZONE)->toDateString();
        $open = $groups->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            ->get();

        return response()->json($open->map(fn (StudyGroup $group) => [
            ...$group->only(['id', 'name', 'name_en', 'details', 'details_en', 'schedule']),
            'start_date' => $group->start_date->toDateString(),
            'end_date' => $group->end_date?->toDateString(),
            'seats_left' => max(0, $group->capacity - $group->active_bookings_count),
        ]));
    }

    public function store(Request $request)
    {
        return response()->json(StudyGroup::create($this->validated($request)), 201);
    }

    public function update(Request $request, StudyGroup $group)
    {
        $group->update($this->validated($request));

        return response()->json($group);
    }

    /**
     * A group with bookings can only be hidden, so students' details are never lost with it.
     */
    public function destroy(StudyGroup $group)
    {
        if ($group->bookings()->exists()) {
            return response()->json(['code' => 'has_bookings'], 409);
        }
        $group->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'details' => 'nullable|string|max:2000',
            'details_en' => 'nullable|string|max:2000',
            'schedule' => 'required|array|min:1|max:7',
            'schedule.*' => 'array:day,start,end',
            'schedule.*.day' => 'required|integer|between:0,6|distinct',
            'schedule.*.start' => 'required|date_format:H:i',
            'schedule.*.end' => 'required|date_format:H:i|after:schedule.*.start',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'capacity' => 'required|integer|between:1,1000',
            'is_active' => 'boolean',
        ]);
    }
}
