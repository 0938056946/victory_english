<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Course;
use App\Models\Order;
use App\Models\TrialAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class LessonController extends Controller
{

    public function getLessons($courseId)
    {
        $user = Auth::user();
        Log::info("\ud83d\udc64 USER ID: " . ($user?->id ?? 'null'));

        if (!$user) {
            return response()->json(['message' => 'Bạn cần đăng nhập để xem bài học'], 401);
        }

        $course = Course::with(['lessons' => function ($query) {
            $query->withPivot(['expected_score', 'is_trial', 'is_checkpoint', 'order', 'is_final'])
                ->orderBy('course_lesson_links.order');
        }])->find($courseId);

        if (!$course) {
            return response()->json(['message' => 'Không tìm thấy khóa học'], 404);
        }

        $hasAccess = Order::where('user_id', $user->id)
            ->where('course_id', $courseId)
            ->where('status', 'completed')
            ->where('vnpay_payment_status', 'completed')
            ->exists();

        $isTrialExpired = false;
        $isTrial = false;

        //học thử 
        if (!$hasAccess) {
            $trial = TrialAccess::firstOrCreate(
                ['user_id' => $user->id, 'course_id' => $courseId],
                ['started_at' => now(), 'expired_at' => now()->addDays(3)]
            );

            if (now()->greaterThan($trial->expired_at)) {
                $isTrialExpired = true;
            }

            $isTrial = true;
        }

        // 🎯 Gom các bài học theo band điểm (expected_score)
        $allLessons = $course->lessons->sortBy(fn($l) => $l->pivot->order);
        $groupedByBand = $allLessons->groupBy(fn($l) => (string)$l->pivot->expected_score);
        $bandScores = $groupedByBand->keys()->sort()->values();
        $unlockedBand = $bandScores->first();


        // Kiểm tra hoàn thành khóa học
        // Cấu hình
        $maxScorePerExercise = 10; // điểm tối đa mỗi bài

        // 📌 Tính điểm phần bài cuối khóa
        $finalLessons = $allLessons->filter(fn($l) => $l->pivot->is_final);
        $finalLessonIds = $finalLessons->pluck('id');
        $finalExerciseIds = \App\Models\Exercise::whereIn('lesson_id', $finalLessonIds)->pluck('id');

        $finalTotal = $finalExerciseIds->count();
        $finalScore = \App\Models\UserExerciseResult::where('user_id', $user->id)
            ->whereIn('exercise_id', $finalExerciseIds)
            ->sum('score');
        $finalScoreRatio = $finalTotal > 0
            ? round(($finalScore / ($finalTotal * $maxScorePerExercise)) * 100, 1)
            : 0;

        // 📌 Tính điểm toàn bộ khóa
        $exerciseIdsInCourse = \App\Models\Exercise::whereIn('lesson_id', $allLessons->pluck('id'))->pluck('id');
        $totalSessions = $exerciseIdsInCourse->count();

        $courseScore = \App\Models\UserExerciseResult::where('user_id', $user->id)
            ->whereIn('exercise_id', $exerciseIdsInCourse)
            ->sum('score');
        $courseScoreRatio = $totalSessions > 0
            ? round(($courseScore / ($totalSessions * $maxScorePerExercise)) * 100, 1)
            : 0;

        // ✅ Hoàn thành nếu:
        $isCourseCompleted = $finalTotal > 0
            && $finalScoreRatio >= 70      // ≥ 70% bài cuối khóa
            && $courseScoreRatio >= 80;   

        foreach ($bandScores as $index => $bandScore) {
            Log::info("\u25b6\ufe0f Đang xét band $bandScore");

            if ($index === 0) {
                $unlockedBand = (float) $bandScore;
                Log::info("\ud83c\udf89 Mở khóa band đầu tiên $bandScore");
                continue;
            }

            $prevBandScore = $bandScores[$index - 1];
            $prevLessons = $groupedByBand[$prevBandScore] ?? collect();
            $normalLessons = $prevLessons->filter(fn($l) => !$l->pivot->is_checkpoint);
            $normalLessonIds = $normalLessons->pluck('id');
            $normalExerciseIds = \App\Models\Exercise::whereIn('lesson_id', $normalLessonIds)->pluck('id');

            // ✅ Tổng số bài
            $totalExercises = $normalExerciseIds->count();

            // ✅ Tổng điểm user đạt được
            $completedGood = \App\Models\UserExerciseResult::where('user_id', $user->id)
                ->whereIn('exercise_id', $normalExerciseIds)
                ->sum('score');

            // ✅ Mỗi bài tối đa bao nhiêu điểm (ví dụ 10 điểm/bài)
            $maxScorePerExercise = 10;

            // ✅ Tính phần trăm hoàn thành theo điểm trung bình
            $passRatio = $totalExercises > 0
                ? round(($completedGood / ($totalExercises * $maxScorePerExercise)) * 100, 1)
                : 0;

            Log::info("✅ Band $prevBandScore: $totalExercises bài, Tổng điểm: $completedGood, Tỉ lệ: $passRatio%");

            if ($passRatio >= 70) {
                // ✅ Kiểm tra checkpoint trong band hiện tại (bandScore)
                $checkpointLessons = ($groupedByBand[$bandScore] ?? collect())->filter(fn($l) => $l->pivot->is_checkpoint);
                Log::info("🔍 Số bài checkpoint trong band $bandScore: " . $checkpointLessons->count());

                if ($checkpointLessons->isNotEmpty()) {
                    $checkpointLessonIds = $checkpointLessons->pluck('id');
                    $checkpointExerciseIds = \App\Models\Exercise::whereIn('lesson_id', $checkpointLessonIds)->pluck('id');
                    $checkpointPassed = \App\Models\UserExerciseResult::where('user_id', $user->id)
                        ->whereIn('exercise_id', $checkpointExerciseIds)
                        ->where('status', 'good')
                        ->count();

                    $checkpointTotal = $checkpointExerciseIds->count();
                    $checkpointRatio = $checkpointTotal > 0 ? ($checkpointPassed / $checkpointTotal) * 100 : 0;
                    Log::info("🛑 Có checkpoint! Bài: $checkpointTotal, Good: $checkpointPassed, Ratio: $checkpointRatio%");

                    if ($checkpointRatio < 70) {
                        Log::info("❌ Chưa qua checkpoint band $bandScore → break");
                        break;
                    }
                }

                Log::info("🎉 Mở khóa band $bandScore");
                $unlockedBand = (float) $bandScore;
            } else {
                Log::info("❌ Chưa đủ điều kiện bài thường band $prevBandScore → break");
                break;
            }
        }

        $lessons = $allLessons->map(function ($lesson) use (
            $unlockedBand,
            $hasAccess,
            $course,
            $isTrial,
            $isTrialExpired,


        ) {
            $expected = round((float) $lesson->pivot->expected_score, 2);
            $isTrialLesson = $lesson->pivot->is_trial;
            $isCheckpoint = $lesson->pivot->is_checkpoint;

            $shouldLock = false;

            if ($hasAccess) {
                $shouldLock = false;
            } else {
                if ($isTrialLesson && !$isTrialExpired && $expected <= $unlockedBand) {
                    $shouldLock = false;
                } else {
                    $shouldLock = true;
                }
            }
            $exerciseIds = \App\Models\Exercise::where('lesson_id', $lesson->id)->pluck('id');
            $total = $exerciseIds->count();

            $sumScore = \App\Models\UserExerciseResult::where('user_id', Auth::id())
                ->whereIn('exercise_id', $exerciseIds)
                ->sum('score');

            $progress = $total > 0 ? round(($sumScore / ($total * 10)) * 100, 1) : 0;
            return [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'description' => $lesson->description,
                'expected_score' => $expected,
                'course_type' => $course->slug,
                'is_trial' => $isTrialLesson,
                'is_checkpoint' => $isCheckpoint,
                'is_locked' => $shouldLock,
                'is_final' => $lesson->pivot->is_final, 
                'progress_percent' => $progress,
            ];
        })->values();

        return response()->json([
            'unlocked_band_score' => $unlockedBand,
            'lessons' => $lessons,
            'is_course_completed' => $isCourseCompleted,
            'is_trial_expired' => $isTrialExpired,
        ], 200);
    }



    private function resolveLessonAccess($userId, $lessonId)
    {
        $courseIds = DB::table('course_lesson_links')
            ->where('lesson_id', $lessonId)
            ->pluck('course_id');

        if ($courseIds->isEmpty()) {
            return [false, false, null, null];
        }

        // ✅ Kiểm tra xem user đã mua khóa nào trong số đó chưa
        $order = Order::where('user_id', $userId)
            ->whereIn('course_id', $courseIds)
            ->where('status', 'completed')
            ->where('vnpay_payment_status', 'completed')
            ->first();

        if ($order) {
            return [true, false, $order->course_id, null];
        }

        // ✅ Nếu chưa mua, check thử học thử còn hạn khóa nào không
        $trial = TrialAccess::where('user_id', $userId)
            ->whereIn('course_id', $courseIds)
            ->orderBy('expired_at', 'desc')
            ->first();

        if ($trial && now()->between($trial->started_at, $trial->expired_at)) {
            return [true, true, $trial->course_id, $trial->expired_at];
        }

        if ($trial && now()->greaterThan($trial->expired_at)) {
            return [false, true, $trial->course_id, $trial->expired_at];
        }

        return [false, false, $courseIds->first(), null];
    }


    // public function show($id)
    // {
    //     $user = Auth::user();
    //     $lesson = Lesson::findOrFail($id);

    //     [$canAccess, $isTrial, $courseId, $trialExpiredAt] = $this->resolveLessonAccess($user->id, $id);

    //     if (!$courseId) {
    //         return response()->json(['message' => 'Bài học không thuộc khóa học nào'], 404);
    //     }

    //     if (!$canAccess) {
    //         return response()->json([
    //             'message' => $isTrial ? 'Hết thời gian học thử' : 'Bạn cần thanh toán để xem nội dung bài học',
    //             'trial_expired_at' => $trialExpiredAt,
    //         ], 403);
    //     }

    //     $exercises = \App\Models\Exercise::where('lesson_id', $lesson->id)->get();

    //     return response()->json([
    //         'id' => $lesson->id,
    //         'title' => $lesson->title,
    //         'content' => $lesson->content,
    //         'video_url' => $lesson->video_url,
    //         'exercises' => $exercises,
    //         'is_trial' => $isTrial,
    //         'trial_expired_at' => $trialExpiredAt,
    //     ]);
    // }

    public function getExercisesByLesson($lessonId)
    {
        $user = Auth::user();
        $lesson = Lesson::find($lessonId);
        if (!$lesson) {
            return response()->json(['message' => 'Không tìm thấy bài học'], 404);
        }

        [$canAccess, $isTrial, $courseId, $trialExpiredAt] = $this->resolveLessonAccess($user->id, $lessonId);

        if (!$courseId) {
            return response()->json(['message' => 'Bài học không thuộc khóa học nào'], 404);
        }

        if (!$canAccess) {
            return response()->json([
                'message' => $isTrial ? 'Hết thời gian học thử' : 'Bạn chưa có quyền truy cập bài tập',
                'trial_expired_at' => $trialExpiredAt,
            ], 403);
        }

        // 🔍 Lấy course_slug từ bảng course_lesson_links
        $course = \App\Models\Course::find($courseId);
        if (!$course) {
            return response()->json(['message' => 'Không tìm thấy khóa học'], 404);
        }

        return response()->json([
            'lesson_id' => $lesson->id,
            'lesson_title' => $lesson->title,
            'course_id' => $course->id,
            'course_slug' => $course->slug,
            'exercises' => $lesson->exercises,
        ], 200);
    }

    public function getExerciseDetail($id)
    {
        $user = Auth::user();
        $exercise = \App\Models\Exercise::find($id);

        if (!$exercise) {
            return response()->json(['message' => 'Không tìm thấy bài tập'], 404);
        }

        $lesson = \App\Models\Lesson::find($exercise->lesson_id);
        if (!$lesson) {
            return response()->json(['message' => 'Bài tập không thuộc bài học nào'], 404);
        }

        // ✅ Sử dụng lại logic resolveLessonAccess
        [$canAccess, $isTrial, $courseId, $trialExpiredAt] = $this->resolveLessonAccess($user->id, $lesson->id);

        if (!$courseId) {
            return response()->json(['message' => 'Không tìm thấy khóa học liên quan'], 404);
        }

        if (!$canAccess) {
            return response()->json([
                'message' => $isTrial ? 'Hết thời gian học thử' : 'Bạn cần thanh toán để truy cập bài tập này',
                'trial_expired_at' => $trialExpiredAt,
            ], 403);
        }

        return response()->json([
            'exercise' => $exercise,
            'lesson_title' => $lesson->title,
            'is_trial' => $isTrial,
            'trial_expired_at' => $trialExpiredAt,
        ]);
    }
}
