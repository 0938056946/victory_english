<?php

namespace App\Http\Controllers;

use App\Models\LearningGoal;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LearningGoalController extends Controller
{
    public function show($courseId)
    {
        $goal = LearningGoal::where('user_id', Auth::id())
            ->where('course_id', $courseId)
            ->first();

        return response()->json($goal);
    }

    public function store(Request $request)
    {
        // Log dữ liệu request
        Log::info('[GoalStore] Dữ liệu đầu vào:', $request->all());

        $data = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'start_date' => 'required|date',
            'target_completion_days' => 'required|integer|min:1',
        ]);

        $userId = Auth::id();
        Log::info("[GoalStore] User ID: $userId - Course ID: {$data['course_id']}");

        // Kiểm tra đơn hàng
        $hasPurchased = DB::table('orders')
            ->where('user_id', $userId)
            ->where('course_id', $data['course_id'])
            ->where('status', 'completed')
            ->where('vnpay_payment_status', 'completed')
            ->exists();

        Log::info("[GoalStore] Has purchased: " . ($hasPurchased ? 'YES' : 'NO'));

        if (!$hasPurchased) {
            Log::warning("[GoalStore] Người dùng chưa mua khóa học.");
            return response()->json([
                'message' => 'Bạn cần mua khóa học trước khi đặt mục tiêu.'
            ], 403);
        }

        // Lưu mục tiêu
        $goal = LearningGoal::updateOrCreate(
            [
                'user_id' => $userId,
                'course_id' => $data['course_id'],
            ],
            [
                'start_date' => $data['start_date'],
                'target_completion_days' => $data['target_completion_days'],
            ]
        );

        Log::info('[GoalStore] Mục tiêu đã được lưu:', $goal->toArray());

        return response()->json([
            'message' => 'Mục tiêu đã được lưu thành công.',
            'goal' => $goal,
            'has_goal' => true,
        ]);
    }

    public function showWithProgress($courseId)
    {
        $userId = Auth::id();

        $goal = LearningGoal::where('user_id', $userId)
            ->where('course_id', $courseId)
            ->first();

        if (!$goal) {
            return response()->json(['message' => 'Chưa có mục tiêu cho khóa học này.'], 404);
        }

        $course = Course::findOrFail($courseId);

        // ✅ Tổng số bài (exercise) trong khóa học
        $totalSessions = DB::table('course_lesson_links')
            ->join('lessons', 'lessons.id', '=', 'course_lesson_links.lesson_id')
            ->join('exercises', 'exercises.lesson_id', '=', 'lessons.id')
            ->where('course_lesson_links.course_id', $courseId)
            ->count();

        // ✅ Danh sách bài học đã làm
        $userExercises = DB::table('user_exercise_results')
            ->join('exercises', 'exercises.id', '=', 'user_exercise_results.exercise_id')
            ->join('lessons', 'lessons.id', '=', 'exercises.lesson_id')
            ->join('course_lesson_links', 'course_lesson_links.lesson_id', '=', 'lessons.id')
            ->where('course_lesson_links.course_id', $courseId)
            ->where('user_exercise_results.user_id', $userId)
            ->select('user_exercise_results.exercise_id', 'user_exercise_results.created_at')
            ->distinct()
            ->get();

        $actualCompleted = $userExercises->count();

        // ✅ Timezone và tính toán ngày
        $timezone = config('app.timezone');
        $startDate = \Carbon\Carbon::parse($goal->start_date)->setTimezone($timezone)->startOfDay();
        $today = now($timezone)->startOfDay();

        $daysPassed = $startDate->diffInDays($today, false); // hoặc: $today->diffInDays($startDate, false) → đều được
        $daysPassedForCalc = max($daysPassed, 0);


        // ✅ Tiến độ học dự kiến và thực tế
        $sessionsPerDay = $totalSessions / max($goal->target_completion_days, 1);
        $expectedCompleted = floor($sessionsPerDay * $daysPassedForCalc);
        $progressRate = round($actualCompleted / max($totalSessions, 1) * 100, 1);

        // ✅ Nếu đã hoàn thành toàn bộ
        $actualDaysToFinish = null;
        $lateDays = null;
        $status = '';

        if ($actualCompleted >= $totalSessions) {
            $latest = $userExercises->max('created_at');
            if ($latest) {
                $lastDone = \Carbon\Carbon::parse($latest)->setTimezone($timezone)->startOfDay();
                $actualDaysToFinish = $startDate->diffInDays($lastDone) + 1; // +1 để tính cả ngày đầu tiên

                if ($actualDaysToFinish > $goal->target_completion_days) {
                    $lateDays = $actualDaysToFinish - $goal->target_completion_days;
                    $status = "Bạn đã hoàn thành toàn bộ bài học nhưng trễ $lateDays ngày 😅";
                } else {
                    $earlyDays = $goal->target_completion_days - $actualDaysToFinish;
                    $status = $earlyDays > 0
                        ? "Bạn hoàn thành sớm hơn kế hoạch $earlyDays ngày 🎉"
                        : "Bạn đã hoàn thành toàn bộ bài học đúng thời hạn 🎉";
                }
            }
        } elseif ($daysPassed < 0) {
            $status = "Chưa đến ngày bắt đầu học 📅";
        } elseif ($daysPassed > $goal->target_completion_days) {
            $status = "Đã hết thời gian học 🎯. Bạn đã hoàn thành $progressRate% tổng số bài học.";
        } elseif ($daysPassed === 0 && $actualCompleted > 0) {
            $status = "Bạn đã bắt đầu học sớm với $actualCompleted bài học 💪";
        } elseif ($actualCompleted < $expectedCompleted) {
            $behind = $expectedCompleted - $actualCompleted;
            $status = "Bạn đang chậm $behind bài học so với kế hoạch 😢";
        } elseif ($actualCompleted == $expectedCompleted) {
            $status = "Bạn đang học đúng tiến độ 🎯";
        } else {
            $ahead = $actualCompleted - $expectedCompleted;
            $status = "Bạn đang vượt kế hoạch $ahead bài học 🎉 Tuyệt vời! Hãy tiếp tục giữ vững phong độ nhé!";
        }

        return response()->json([
            'goal' => $goal,
            'course_title' => $course->title,
            'total_sessions' => $totalSessions,
            'actual_completed_sessions' => $actualCompleted,
            'start_date_local' => $startDate,
            'today' => $today,
            'days_passed' => $daysPassedForCalc,
            'expected_completed_sessions' => $expectedCompleted,
            'progress_rate_percent' => $progressRate,
            'actual_days_to_finish' => $actualDaysToFinish,
            'late_days' => $lateDays,
            'status_message' => $status,
        ]);
    }
}
