<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\UserExerciseResult;
use App\Models\UserCourseProgress;
use App\Models\Exercise;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class UserCourseProgressController extends Controller
{
    public function getAndUpdate(Request $request)
    {
        $user = $request->user();
        $userId = $user->id;

        // 1. Lấy tất cả kết quả bài tập của user
        $results = UserExerciseResult::where('user_id', $userId)->get();

        if ($results->isEmpty()) {
            return response()->json([
                'progress' => [],
                'weekly_activity' => [],
            ]);
        }

        // 2. Mapping exercise_id -> lesson_id
        $exerciseIds = $results->pluck('exercise_id')->unique();
        $exerciseLessonMap = Exercise::whereIn('id', $exerciseIds)->pluck('lesson_id', 'id');

        // 3. Mapping lesson_id -> course_id
        $lessonIds = $exerciseLessonMap->values();
        $lessonCourseMap = DB::table('course_lesson_links')
            ->whereIn('lesson_id', $lessonIds)
            ->pluck('course_id', 'lesson_id');

        // 4. Gom kết quả theo course
        $courses = [];
        foreach ($results as $res) {
            $exerciseId = $res->exercise_id;
            $lessonId = $exerciseLessonMap[$exerciseId] ?? null;
            $courseId = $lessonId ? ($lessonCourseMap[$lessonId] ?? null) : null;
            if ($courseId) {
                $courses[$courseId][] = [
                    'exercise_id' => $exerciseId,
                    'score' => $res->score,
                    'created_at' => $res->created_at,
                ];
            }
        }

        // 5. Lấy danh sách khoá đã mua hoặc được trial
        $purchasedCourseIds = array_map('intval', DB::table('orders')
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->where(function ($q) {
                $q->where('vnpay_payment_status', 'completed')
                    ->orWhereNull('vnpay_payment_status');
            })
            ->pluck('course_id')
            ->toArray());

        $trialCourseIds = array_map('intval', DB::table('trial_accesses')
            ->where('user_id', $userId)
            ->pluck('course_id')
            ->toArray());

        $accessibleCourseIds = array_unique(array_merge($purchasedCourseIds, $trialCourseIds));

        // 6. Tính toán tiến độ từng khóa học
        foreach ($courses as $courseId => $data) {
            if (!in_array($courseId, $accessibleCourseIds)) continue;

            $completedExercise = collect($data)->pluck('exercise_id')->unique()->count();
            $totalScore = collect($data)->sum('score');
            $totalExercises = collect($data)->count();
            $averageScore = $totalExercises > 0
                ? round(($totalScore / ($totalExercises * 10)) * 100, 2)
                : 0;

            $status = $completedExercise > 0 ? 'in_progress' : 'not_started';

            $totalLessons = DB::table('course_lesson_links')
                ->where('course_id', $courseId)
                ->pluck('lesson_id');

            $totalExercise = Exercise::whereIn('lesson_id', $totalLessons)->count();

            $completionRate = $totalExercise > 0
                ? round(($completedExercise / $totalExercise) * 100, 2)
                : 0;

            $isCompleted = $completedExercise === $totalExercise;

            UserCourseProgress::updateOrCreate(
                ['user_id' => $userId, 'course_id' => $courseId],
                [
                    'total_exercise' => $totalExercise,
                    'completed_exercise' => $completedExercise,
                    'average_score' => $averageScore,
                    'status' => $isCompleted ? 'completed' : $status,
                    'started_at' => now(),
                    'completed_at' => $isCompleted ? now() : null,
                    'completion_rate' => $completionRate,
                ]
            );
        }

        // 7. Trả về progress chi tiết
        $progress = UserCourseProgress::where('user_course_progress.user_id', $userId)
            ->join('courses', 'user_course_progress.course_id', '=', 'courses.id')
            ->whereIn('user_course_progress.course_id', $accessibleCourseIds)
            ->select(
                'user_course_progress.*',
                'courses.title as course_title',
                'courses.slug as course_slug',
                'courses.id as course_id'
            )
            ->get()
            ->map(function ($item) use ($purchasedCourseIds, $trialCourseIds) {
                $courseId = intval($item->course_id);
                $item->access_type = in_array($courseId, $purchasedCourseIds)
                    ? 'purchased'
                    : (in_array($courseId, $trialCourseIds) ? 'trial' : null);

                $item->completed_sessions = $item->completed_exercise;
                $item->total_sessions = $item->total_exercise;

                $item->completion_rate = $item->total_sessions > 0
                    ? round(($item->completed_sessions / $item->total_sessions) * 100, 2)
                    : 0;

                return $item;
            })
            ->values();

        // 8. So sánh tiến độ theo từng khóa học theo tuần
        $startOfThisWeek = Carbon::now()->startOfWeek();
        $endOfThisWeek = Carbon::now()->endOfWeek();
        $startOfLastWeek = Carbon::now()->subWeek()->startOfWeek();
        $endOfLastWeek = Carbon::now()->subWeek()->endOfWeek();

        $weeklyActivity = [];

        foreach ($courses as $courseId => $data) {
            $thisWeek = collect($data)->filter(function ($res) use ($startOfThisWeek, $endOfThisWeek) {
                return $res['created_at'] >= $startOfThisWeek && $res['created_at'] <= $endOfThisWeek;
            })->count();

            $lastWeek = collect($data)->filter(function ($res) use ($startOfLastWeek, $endOfLastWeek) {
                return $res['created_at'] >= $startOfLastWeek && $res['created_at'] <= $endOfLastWeek;
            })->count();

            $weeklyActivity[$courseId] = [
                'this_week' => $thisWeek,
                'last_week' => $lastWeek,
            ];
        }

        return response()->json([
            'progress' => $progress,
            'weekly_activity' => $weeklyActivity,
        ]);
    }
}
