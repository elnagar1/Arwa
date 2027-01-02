<?php

namespace App\Http\Controllers;

use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuestionController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['course_id' => 'required|integer']);

        return response()->json(Question::where($filters)->orderByDesc('id')->get());
    }

    public function store(Request $request)
    {
        return response()->json(Question::create($this->validated($request)), 201);
    }

    public function update(Request $request, Question $question)
    {
        $question->update($this->validated($request));

        return response()->json($question);
    }

    public function destroy(Question $question)
    {
        $question->delete();

        return response()->json(null, 204);
    }

    /** Adds many questions at once, or none if any of them is wrong. */
    public function import(Request $request)
    {
        $target = $request->validate([...$this->targetRules($request), 'rows' => 'required|array|max:300']);
        $rows = $request->validate($this->questionRules('rows.*.'))['rows'];

        DB::transaction(function () use ($rows, $target) {
            foreach ($rows as $row) {
                Question::create([...$row, 'course_id' => $target['course_id'], 'video_id' => $target['video_id'] ?? null]);
            }
        });

        return response()->json(['count' => count($rows)], 201);
    }

    private function validated(Request $request): array
    {
        return $request->validate([...$this->targetRules($request), ...$this->questionRules()]);
    }

    private function targetRules(Request $request): array
    {
        return [
            'course_id' => 'required|integer|exists:courses,id',
            'video_id' => ['nullable', Rule::exists('videos', 'id')->where('course_id', (int) $request->input('course_id'))],
        ];
    }

    private function questionRules(string $prefix = ''): array
    {
        $rules = [
            'text' => 'required|string|max:2000',
            'text_en' => 'nullable|string|max:2000',
            'options' => 'required|array|list|min:2|max:6',
            'options.*' => 'required|string|max:500',
            'options_en' => ['nullable', 'array', 'list', $this->sameSizeAsOptions()],
            'options_en.*' => 'required|string|max:500',
            'correct' => ['required', 'integer', 'min:0', $this->pointsToAnOption()],
            'explanation' => 'nullable|string|max:2000',
            'explanation_en' => 'nullable|string|max:2000',
            'difficulty' => ['required', Rule::in(Question::DIFFICULTIES)],
        ];

        return array_combine(array_map(fn ($key) => $prefix.$key, array_keys($rules)), $rules);
    }

    private function sameSizeAsOptions(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_array($value) && count($value) !== $this->optionCount($attribute, 'options_en')) {
                $fail('The translated options must match the options.');
            }
        };
    }

    private function pointsToAnOption(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if ((int) $value >= $this->optionCount($attribute, 'correct')) {
                $fail('The correct answer must be one of the options.');
            }
        };
    }

    private function optionCount(string $attribute, string $field): int
    {
        return count((array) request()->input(substr($attribute, 0, -strlen($field)).'options'));
    }
}
