<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\UserExerciseResult;
use App\Models\UserCourseProgress;
use App\Models\Answer;
use App\Models\Question;
use App\Models\Exercise;
use Illuminate\Support\Facades\Auth;

class UserExerciseResultController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        $exerciseId = $request->input('exercise_id');

        // Lấy toàn bộ câu hỏi trong bài tập
        $questionIds = Question::where('exercise_id', $exerciseId)->pluck('id');
        $totalQuestions = $questionIds->count();

        // Đáp án của user cho bài tập này
        $userAnswers = Answer::whereIn('question_id', $questionIds)
            ->where('user_id', $user->id)
            ->get();

        // ⚠️ Ép kiểu để tránh lỗi kiểu dữ liệu (đôi khi is_correct là string '1' thay vì int 1)
        $correctCount = $userAnswers->filter(fn($a) => (int)$a->is_correct === 1)->count();
        $answeredCount = $userAnswers->count();
        $unansweredCount = $totalQuestions - $answeredCount;

        $score = $totalQuestions > 0
            ? round(($correctCount / $totalQuestions) * 10, 2)
            : 0;

        // Gán trạng thái theo điểm
        $exerciseStatus = match (true) {
            $score >= 7 => 'good',
            $score >= 4 => 'average',
            default     => 'weak',
        };

        // Lưu kết quả bài tập
        $result = UserExerciseResult::updateOrCreate(
            [
                'user_id' => $user->id,
                'exercise_id' => $exerciseId,
            ],
            [
                'total_questions' => $totalQuestions,
                'correct' => $correctCount,
                'score' => $score,
                'status' => $exerciseStatus,
                'duration' => $request->input('duration'),
                'completed_at' => now(),
            ]
        );

        // === TÍNH TIẾN ĐỘ KHÓA HỌC ===
        $lessonId = Exercise::where('id', $exerciseId)->value('lesson_id');
        $courseId = DB::table('course_lesson_links')->where('lesson_id', $lessonId)->value('course_id');

        // Tìm các exercise thuộc khóa học này
        $exerciseIds = DB::table('exercises')
            ->join('course_lesson_links', 'exercises.lesson_id', '=', 'course_lesson_links.lesson_id')
            ->where('course_lesson_links.course_id', $courseId)
            ->pluck('exercises.id');

        // Lấy kết quả các bài tập user đã làm trong khóa học
        $results = UserExerciseResult::where('user_id', $user->id)
            ->whereIn('exercise_id', $exerciseIds)
            ->get();

        $totalCorrect = $results->sum('correct');
        $totalInCourse = $results->sum('total_questions');

        $courseProgress = $totalInCourse > 0
            ? round(($totalCorrect / $totalInCourse) * 100, 2)
            : 0;

        // Cập nhật bảng user_course_progress
        UserCourseProgress::updateOrCreate(
            ['user_id' => $user->id, 'course_id' => $courseId],
            [
                'completed_lessons' => $results->count(),
                'average_score' => $courseProgress,
                'status' => 'in_progress',
                'started_at' => now(),
                'completed_at' => null,
            ]
        );

        return response()->json([
            'message' => 'Đã lưu kết quả.',
            'result' => $result,
            'score' => $score,
            'status' => $exerciseStatus,
            'unanswered' => $unansweredCount,
            'course_progress' => $courseProgress,
        ]);
    }
    public function getResultDetail($exerciseId)
    {
        $user = Auth::guard('sanctum')->user();

        $exercise = Exercise::with('questions.options')->findOrFail($exerciseId);

        $answers = Answer::where('user_id', $user->id)
            ->whereIn('question_id', $exercise->questions->pluck('id'))
            ->get()
            ->keyBy('question_id');

        $result = UserExerciseResult::where('user_id', $user->id)
            ->where('exercise_id', $exerciseId)
            ->latest()
            ->first();

        return response()->json([
            // File: Controller
            'exercise' => [
                'title' => $exercise->title,
                'questions' => $exercise->questions->map(function ($q) use ($answers) {
                    $answer = $answers->get($q->id);

                    // Lấy type câu hỏi
                    $type = $q->type;

                    // Đáp án đúng
                    $correct_answer = is_array(json_decode($q->correct_answer))
                        ? json_decode($q->correct_answer)[0]
                        : $q->correct_answer;

                    return [
                        'type' => $type,
                        'question' => $q->content,
                        'options' => in_array($type, ['multiple_choice', 'checkbox']) ? $q->options : null,
                        'user_answer' => $answer?->user_answer,
                        'is_correct' => $answer?->is_correct,
                        'correct_answer' => $correct_answer,
                        'explanation' => $q->explanation,
                    ];
                }),
            ],

            'score' => $result?->score,
            'status' => $result?->status,
        ]);
    }
}
