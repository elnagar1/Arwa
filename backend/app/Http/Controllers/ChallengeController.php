<?php

namespace App\Http\Controllers;

use App\Models\DailyAnswer;
use App\Models\PointEntry;
use App\Models\Question;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Http\Request;

/** The question of the day and the leaderboard. */
class ChallengeController extends Controller
{
    private const LEADERS = 10;

    public function daily(Request $request)
    {
        $student = $this->student($request);
        $answered = $student ? DailyAnswer::where('user_id', $student->id)->whereDate('date', $this->today())->first() : null;
        if ($answered) {
            return response()->json($this->result($answered));
        }
        $question = $this->questionOfTheDay($student);

        return response()->json(['question' => $question ? Question::withoutAnswer($question->snapshot()) : null, 'answer' => null]);
    }

    public function answer(Request $request)
    {
        $data = $request->validate(['question_id' => 'required|integer', 'answer' => 'required|integer|between:0,5']);
        $student = $request->user();
        $question = $this->questionOfTheDay($student);
        // The question can change under an open page, at midnight or when questions are added.
        if ($question?->id !== $data['question_id']) {
            return response()->json(['code' => 'changed'], 409);
        }

        $right = $question->correct === $data['answer'];
        $today = $this->today();
        $answer = DailyAnswer::where('user_id', $student->id)->whereDate('date', $today)->first()
            ?? DailyAnswer::create([
                'user_id' => $student->id, 'date' => $today, 'question' => $question->snapshot(), 'answer' => $data['answer'], 'is_correct' => $right,
            ]);
        PointEntry::award($student, "daily:$today", $answer->is_correct ? PointEntry::DAILY_CORRECT : PointEntry::DAILY_TRIED);

        return response()->json($this->result($answer));
    }

    /** This month's points in the student's school year. Others only ever see a first name. */
    public function leaderboard(Request $request)
    {
        $student = $request->user();
        $since = now(StudyGroup::TIMEZONE)->startOfMonth()->utc();
        $ranking = User::where('role', 'student')->where('grade', $student->grade)
            ->where(fn ($query) => $query->where('on_leaderboard', true)->orWhere('id', $student->id))
            ->whereHas('points', fn ($query) => $query->where('created_at', '>=', $since))
            ->withSum(['points' => fn ($query) => $query->where('created_at', '>=', $since)], 'points')
            ->orderByDesc('points_sum_points')->orderBy('id')
            ->get(['id', 'name', 'on_leaderboard']);

        $rows = $ranking->map(fn (User $user, int $index) => [
            'rank' => $index + 1,
            'name' => strtok(trim($user->name), ' '),
            'points' => (int) $user->points_sum_points,
            'me' => $user->id === $student->id,
        ]);

        return response()->json($rows->filter(fn (array $row) => $row['rank'] <= self::LEADERS || $row['me'])->values());
    }

    private function questionOfTheDay(?User $student): ?Question
    {
        $pool = Question::query()
            ->whereHas('course', fn ($query) => $query->where('is_published', true)
                ->when($student, fn ($query) => $query->where(fn ($query) => $query->whereNull('grade')->orWhere('grade', $student->grade))))
            ->where(fn ($query) => $query->whereNull('video_id')->orWhereRelation('video', 'is_locked', false));
        $count = $pool->count();

        return $count ? $pool->orderBy('id')->offset(crc32($this->today()) % $count)->first() : null;
    }

    private function result(DailyAnswer $answer): array
    {
        return ['question' => $answer->question, 'answer' => $answer->answer];
    }

    private function today(): string
    {
        return now(StudyGroup::TIMEZONE)->toDateString();
    }
}
