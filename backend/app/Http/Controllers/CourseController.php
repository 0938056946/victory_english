<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\Request;
use App\Models\UserCourseProgress;
use App\Models\Exercise;
use App\Models\LearningGoal;
use App\Models\Order;
use App\Models\UserExerciseResult;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CourseController extends Controller
{
    /**
     * API: Lấy thông tin khóa học theo ID
     */

    public function getById($id)
    {
        $course = Course::select(
            'id',
            'title',
            'price',
            'sale_price',
            'sale_start',
            'sale_end',
            'description',
            'course_details',
            'slug',
            'level',
            'created_at'
        )->findOrFail($id);

        $finalPrice = $course->price;
        $discountPercent = 0;
        $isOnSale = false;
        $today = Carbon::today();

        if (
            $course->sale_price &&
            $course->sale_start &&
            $course->sale_end
        ) {
            $startDate = Carbon::parse($course->sale_start)->startOfDay();
            $endDate = Carbon::parse($course->sale_end)->endOfDay();

            if ($today->between($startDate, $endDate)) {
                $finalPrice = $course->sale_price;
                $discountPercent = round(100 - ($finalPrice / $course->price * 100));
                $isOnSale = true;
            }
        }

        // ✅ Kiểm tra user đã mua khóa học chưa


        return response()->json([
            'id' => $course->id,
            'title' => $course->title,
            'price' => $course->price,
            'sale_price' => $course->sale_price,
            'description' => $course->description,
            'course_details' => $course->course_details,
            'slug' => $course->slug,
            'level' => $course->level,
            'created_at' => Carbon::parse($course->created_at)->format('Y-m-d'),
            'sale_start' => $course->sale_start ? Carbon::parse($course->sale_start)->format('Y-m-d') : null,
            'sale_end' => $course->sale_end ? Carbon::parse($course->sale_end)->format('Y-m-d') : null,
            'final_price' => $finalPrice,
            'discount_percent' => $discountPercent,
            'is_on_sale' => $isOnSale,

        ]);
    }
    /**
     * API: Lấy danh sách các khóa học (có lọc theo category, trạng thái mua, tìm kiếm)
     */

    public function index(Request $request)
    {
        $user = Auth::guard('sanctum')->user(); // ✅ Lấy user 1 lần duy nhất

        $query = Course::with('category');

        // ✅ Lọc theo category (IELTS, TOEIC)
        if ($request->has('category')) {
            $query->whereHas('category', function ($q) use ($request) {
                $q->where('slug', $request->category);
            });
        }

        // ✅ Lọc theo trạng thái đã mua / chưa mua
        if ($request->has('filter') && $user) {
            if ($request->filter === 'purchased') {
                $query->whereHas('orders', function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->where(function ($q2) {
                            $q2->where('status', 'completed')
                                ->orWhere('vnpay_payment_status', 'completed');
                        });
                });
            }

            if ($request->filter === 'not_purchased') {
                $query->whereDoesntHave('orders', function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->where(function ($q2) {
                            $q2->where('status', 'completed')
                                ->orWhere('vnpay_payment_status', 'completed');
                        });
                });
            }
        }

        // ✅ Chỉ lấy khóa học active
        $query->where('status', 'active');

        // ✅ Tìm kiếm theo tiêu đề
        if ($request->has('q')) {
            $query->where('title', 'LIKE', '%' . $request->q . '%');
        }

        // ✅ Sắp xếp mới nhất
        $query->orderBy('created_at', 'desc');

        // ✅ Lấy danh sách khóa học và gắn thông tin phụ
        $courses = $query->get()->map(function ($course) use ($user) {
            $now = Carbon::now();

            $isOnSale = $course->sale_price && $course->sale_start && $course->sale_end &&
                $now->between(Carbon::parse($course->sale_start)->startOfDay(), Carbon::parse($course->sale_end)->endOfDay());

            $course->is_on_sale = $isOnSale;
            $course->final_price = $isOnSale ? $course->sale_price : $course->price;
            $course->discount_percent = $isOnSale
                ? round(100 - ($course->sale_price / $course->price * 100))
                : null;

            // ✅ Kiểm tra đã mua
            $course->is_bought = false;
            if ($user) {
                $course->is_bought = Order::where('user_id', $user->id)
                    ->where('course_id', $course->id)
                    ->where(function ($q) {
                        $q->where('status', 'completed')
                            ->orWhere('vnpay_payment_status', 'completed');
                    })
                    ->exists();
            }

            $course->has_goal = false;
            if ($user) {
                $course->has_goal = LearningGoal::where('user_id', $user->id)
                    ->where('course_id', $course->id)
                    ->exists();
            }
            // ✅ Kiểm tra đã hoàn thành khóa học
            $course->is_completed = false;
            if ($user) {
                $total = DB::table('course_lesson_links')
                    ->join('lessons', 'lessons.id', '=', 'course_lesson_links.lesson_id')
                    ->join('exercises', 'exercises.lesson_id', '=', 'lessons.id')
                    ->where('course_lesson_links.course_id', $course->id)
                    ->count();

                $done = DB::table('user_exercise_results')
                    ->join('exercises', 'exercises.id', '=', 'user_exercise_results.exercise_id')
                    ->join('lessons', 'lessons.id', '=', 'exercises.lesson_id')
                    ->join('course_lesson_links', function ($q) use ($course) {
                        $q->on('course_lesson_links.lesson_id', '=', 'lessons.id')
                            ->where('course_lesson_links.course_id', $course->id);
                    })
                    ->where('user_exercise_results.user_id', $user->id)
                    ->distinct('user_exercise_results.exercise_id')
                    ->count('user_exercise_results.exercise_id');

                $course->is_completed = $total > 0 && $done >= $total;
            }


            return $course;
        });

        return response()->json([
            'data' => $courses
        ]);
    }

    /**
     * API: Lấy danh sách Learning Path theo course (chưa mua)
     */
    // public function getLearningPaths($slug, $id)
    // {
    //     Log::info('🔍 Kiểm tra khóa học theo slug và id:', ['slug' => $slug, 'id' => $id]);

    //     $course = Course::where('id', $id)->where('slug', $slug)->first();

    //     if (!$course) {
    //         return response()->json(['error' => 'Course Not Found'], 404);
    //     }

    //     $lessonIds = DB::table('course_lesson_links')
    //         ->where('course_id', $id)
    //         ->pluck('lesson_id');

    //     $exercises = Exercise::whereIn('lesson_id', $lessonIds)
    //         ->orderBy('id')
    //         ->get();

    //     $user = Auth::guard('sanctum')->user();

    //     if (!$user) {
    //         return response()->json([
    //             'status' => 'guest',
    //             'paths' => $exercises->map(fn($e) => [
    //                 'id' => $e->id,
    //                 'title' => $e->title,
    //                 'skill' => $e->skill,
    //                 'level' => $e->level,
    //                 'estimated_duration' => 30,
    //             ]),
    //         ]);
    //     }

    //     $hasProgress = UserCourseProgress::where('user_id', $user->id)
    //         ->where('course_id', $id)
    //         ->exists();

    //     if (!$hasProgress) {
    //         return response()->json([
    //             'status' => 'not_purchased',
    //             'paths' => $exercises->map(fn($e) => [
    //                 'id' => $e->id,
    //                 'title' => $e->title,
    //                 'skill' => $e->skill,
    //                 'level' => $e->level,
    //                 'estimated_duration' => 30,
    //             ]),
    //         ]);
    //     }

    //     return response()->json([
    //         'status' => 'redirect_to_roadmap',
    //         'message' => 'User đã mua khóa học. Gọi /roadmap để lấy tiến độ cá nhân.',
    //     ]);
    // }

    /**
     * API: Trả về roadmap bài tập (dựa trên tiến độ học)
     */
    public function getRoadmap($slug, $id)
    {
        Log::info('🛣️ Lấy roadmap cho course:', ['slug' => $slug, 'id' => $id]);

        $course = Course::where('id', $id)->where('slug', $slug)->first();
        if (!$course) {
            return response()->json(['error' => 'Course Not Found'], 404);
        }

        // 📌 Lấy danh sách bài học
        $lessonLinks = DB::table('course_lesson_links')
            ->where('course_id', $id)
            ->orderBy('order')
            ->get(['lesson_id', 'order']);

        $orderedLessonIds = $lessonLinks->pluck('lesson_id')->toArray();

        // 📌 Lấy bài tập kèm lesson
        $exercises = Exercise::whereIn('lesson_id', $orderedLessonIds)
            ->with('lesson:id,title')
            ->get()
            ->sortBy(function ($e) use ($orderedLessonIds) {
                return array_search($e->lesson_id, $orderedLessonIds);
            })
            ->values();

        $user = Auth::guard('sanctum')->user();

        // Nếu chưa đăng nhập
        if (!$user) {
            $data = $this->groupExercisesByLesson($exercises, false);
            return response()->json(['purchased' => false, 'data' => $data]);
        }

        // Kiểm tra khóa học đã mua
        $hasProgress = UserCourseProgress::where('user_id', $user->id)
            ->where('course_id', $id)
            ->exists();

        if (!$hasProgress) {
            $data = $this->groupExercisesByLesson($exercises, false);
            return response()->json(['purchased' => false, 'data' => $data]);
        }

        // Lấy kết quả bài tập đã làm
        $results = UserExerciseResult::where('user_id', $user->id)
            ->whereIn('exercise_id', $exercises->pluck('id'))
            ->get()
            ->keyBy('exercise_id');

        $data = $this->groupExercisesByLesson($exercises, true, $results);
        return response()->json(['purchased' => true, 'data' => $data]);
    }

    /**
     * Nhóm bài tập theo lesson
     */
    private function groupExercisesByLesson($exercises, $withResult = false, $results = null)
    {
        return $exercises->groupBy('lesson_id')->map(function ($group) use ($withResult, $results) {
            return [
                'lesson_id' => $group->first()->lesson_id,
                'lesson_title' => $group->first()->lesson->title ?? null,
                'exercises' => $group->map(function ($e) use ($withResult, $results) {
                    return [
                        'id' => $e->id,
                        'title' => $e->title,
                        'skill' => $e->skill,
                        'level' => $e->level,
                        'status' => $withResult
                            ? ($results->get($e->id)->status ?? 'not_started')
                            : 'not_started',
                    ];
                })->values(),
            ];
        })->values();
    }




    /**
     * API: Lấy khóa học theo ID + slug (show chi tiết frontend)
     */

    public function show($slug, $id)
    {
        $course = Course::with('category')->find($id);

        if (!$course) {
            return response()->json(['error' => 'Course Not Found'], 404);
        }

        $today = Carbon::today();
        $discountPercent = 0;
        $isOnSale = false;
        $finalPrice = $course->price;

        // ✅ Kiểm tra giảm giá
        if (
            $course->sale_price &&
            $course->sale_start &&
            $course->sale_end &&
            $course->sale_price < $course->price
        ) {
            $startDate = Carbon::parse($course->sale_start)->startOfDay();
            $endDate = Carbon::parse($course->sale_end)->endOfDay();

            if ($today->between($startDate, $endDate)) {
                $discountPercent = round(100 - ($course->sale_price / $course->price * 100));
                $isOnSale = true;
                $finalPrice = $course->sale_price;
            }
        }

        // ✅ Thông tin user
        $user = Auth::guard('sanctum')->user();
        $goal = null;
        $isCompleted = false;

        if ($user) {
            // ✅ Mục tiêu học
            $goal = LearningGoal::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->first();

            // ✅ Kiểm tra đã hoàn thành
            $total = DB::table('course_lesson_links')
                ->join('lessons', 'lessons.id', '=', 'course_lesson_links.lesson_id')
                ->join('exercises', 'exercises.lesson_id', '=', 'lessons.id')
                ->where('course_lesson_links.course_id', $course->id)
                ->count();

            $done = DB::table('user_exercise_results')
                ->join('exercises', 'exercises.id', '=', 'user_exercise_results.exercise_id')
                ->join('lessons', 'lessons.id', '=', 'exercises.lesson_id')
                ->join('course_lesson_links', function ($q) use ($course) {
                    $q->on('course_lesson_links.lesson_id', '=', 'lessons.id')
                        ->where('course_lesson_links.course_id', $course->id);
                })
                ->where('user_exercise_results.user_id', $user->id)
                ->distinct('user_exercise_results.exercise_id')
                ->count('user_exercise_results.exercise_id');

            $isCompleted = $total > 0 && $done >= $total;
        }

        // ✅ Trả về dữ liệu chi tiết
        $courseData = array_merge(
            $course->toArray(),
            [
                'is_on_sale' => $isOnSale,
                'final_price' => $finalPrice,
                'discount_percent' => $discountPercent,
                'has_goal' => !!$goal,
                'goal_start_date' => $goal?->start_date?->format('Y-m-d'),
                'goal_days' => $goal?->target_completion_days,
                'learning_goal' => $goal ? [
                    'start_date' => $goal->start_date,
                    'target_completion_days' => $goal->target_completion_days,
                ] : null,
                'is_completed' => $isCompleted, // ✅ THÊM
            ]
        );

        return response()->json([
            'course' => $courseData,
        ], 200);
    }


    /**
     * API: Cập nhật thông tin khóa học
     */
    public function update(Request $request, $id)
    {
        $course = Course::findOrFail($id);
        $course->update($request->all());
        return response()->json($course, 200);
    }

    /**
     * API: Tìm kiếm khóa học
     */
    public function search(Request $request)
    {
        $query = Course::query();

        // Lọc theo từ khóa (keyword)
        if ($request->has('keyword')) {
            $keyword = strtolower($request->input('keyword'));

            $query->where(function ($q) use ($keyword) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%$keyword%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%$keyword%"])
                    ->orWhereRaw('LOWER(slug) LIKE ?', ["%$keyword%"])
                    ->orWhereRaw('LOWER(level) LIKE ?', ["%$keyword%"])
                    ->orWhereRaw('LOWER(status) LIKE ?', ["%$keyword%"])
                    ->orWhereRaw('CAST(target_score AS CHAR) LIKE ?', ["%$keyword%"])
                    ->orWhereRaw('LOWER(purpose) LIKE ?', ["%$keyword%"]);
            });
        }

        // Lọc theo level nếu có
        if ($request->filled('level')) {
            $query->where('level', $request->input('level'));
        }

        // Lọc theo status nếu có
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Mặc định lọc theo status = active
        $query->where('status', 'active');

        // Lấy kết quả
        $courses = $query->get();

        return response()->json($courses);
    }

    // Route: GET /api/course-suggestions?current=400&target=700&purpose=di_lam


    public function suggestCourses(Request $request)
    {
        $current = (float) $request->query('current', 0);
        $target = (float) $request->query('target', 0);
        $slug = strtolower($request->query('slug'));
        $purposes = $request->query('purpose'); // => có thể là 1 hoặc nhiều: "di_lam,du_hoc"

        $minScore = 0;
        $maxScore = 999;

        if ($slug === 'ielts') {
            $minScore = max(0, min($current, $target) - 1);
            $maxScore = max($current, $target) + 1;
        } elseif ($slug === 'toeic') {
            $minScore = max(0, min($current, $target) - 100);
            $maxScore = max($current, $target) + 100;
        }

        $query = Course::query()
            ->whereBetween('target_score', [$minScore, $maxScore])
            ->where('status', 'active');

        // ✅ lọc nếu có slug (IELTS/TOEIC)
        if ($slug) {
            $query->whereHas('category', function ($q) use ($slug) {
                $q->whereRaw('LOWER(slug) = ?', [$slug]);
            });
        }

        // ✅ lọc nếu có 1 hoặc nhiều purpose (ví dụ "di_lam,du_hoc")
        if (!empty($purposes)) {
            $purposeArr = explode(',', $purposes);

            $query->where(function ($q) use ($purposeArr) {
                foreach ($purposeArr as $p) {
                    $q->orWhereJsonContains('purpose', $p);
                }
            });
        }

        $courses = $query->orderBy('target_score')->limit(10)->get();

        return response()->json($courses);
    }
}
