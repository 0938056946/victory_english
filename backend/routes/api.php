<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Auth\EmailVerificationRequest;

use App\Http\Controllers\{
    AuthController,
    CourseController,
    CategoryController,
    OrderController,
    LessonController,
    ExerciseController,
    UserExerciseResultController,
    UserCourseProgressController,
    AnswerController,
    UserController,
    TeacherController,
    PromoController,
    ConversationController,
    PlacementTestController,
    CommentController,
    PasswordResetController,
    WritingController,
    LearningGoalController
};

use App\Http\Controllers\Auth\GoogleController;

use App\Http\Controllers\Admin\{
    DashboardController,
    CategoryAdminController,
    CourseAdminController,
    LessonAdminController,
    ExerciseAdminController,
    QuestionAdminController,
    OrderAdminController,
    ExercisePartController,
    QuestionTestAdminController,
    PlacementTestVersionAdminController
};


// ==========================
// 🔐 Auth & Google
// ==========================


Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/auth/google', [GoogleController::class, 'redirect']);
Route::get('/auth/google/callback', [GoogleController::class, 'callback']);

Route::post('/forgot-password', [PasswordResetController::class, 'sendResetPassword']);

Route::post('/verify-email', [AuthController::class, 'verifyEmail']);

// ==========================
// 💬 Chatbot & Translate
// ==========================


Route::post('/translate', function (Request $request) {
    try {
        $text = $request->input('text');
        $response = Http::get('https://translate.googleapis.com/translate_a/single', [
            'client' => 'gtx',
            'sl' => 'en',
            'tl' => 'vi',
            'dt' => 't',
            'q' => $text
        ]);
        return response()->json($response->json());
    } catch (\Throwable $e) {
        return response()->json(['error' => true, 'message' => $e->getMessage()], 500);
    }
});

// ==========================
// 📚 Public - No login required
// ==========================
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses-by-id/{id}', [CourseController::class, 'getById']);
Route::get('/courses/{slug}/{id}', [CourseController::class, 'show']);
Route::get('/course-suggestions', [CourseController::class, 'suggestCourses']);
Route::get('/courses/search', [CourseController::class, 'search']);
// Route::get('/courses/{slug}/{id}/learning-paths', [CourseController::class, 'getLearningPaths']);
Route::get('/courses/{slug}/{id}/roadmap', [CourseController::class, 'getRoadmap']);
Route::get('/exercises/{id}/questions', [ExerciseController::class, 'getExerciseQuestions']);
Route::get('/promos', [PromoController::class, 'index']);

Route::get('/teachers', [TeacherController::class, 'index']);
Route::get('/teachers/{id}', [TeacherController::class, 'show']);
Route::get('/payment/vnpay-return', [OrderController::class, 'vnpayReturn'])->name('payment.vnpay_return');

// ==========================
// 🔐 Protected - User must login
// ==========================
Route::middleware('auth:sanctum')->group(function () {

    // 👤 User info
    Route::get('/user', [UserController::class, 'me']);
    Route::post('/user/update', [UserController::class, 'update']);
    Route::get('/my-courses', [UserController::class, 'myCourses']);
    Route::get('/learning-goals/{course_id}', [LearningGoalController::class, 'show']);
    Route::get('/learning-goals/{course_id}/progress', [LearningGoalController::class, 'showWithProgress']);
    Route::post('/learning-goals', [LearningGoalController::class, 'store']);

    // 📘 Learning progress
    Route::get('/lessons/{courseId}', [LessonController::class, 'getLessons']);
    Route::get('/user-course-progress', [UserCourseProgressController::class, 'getAndUpdate']);
    Route::post('/user-exercise-results', [UserExerciseResultController::class, 'store']);
    Route::get('/exercise-result/{exercise_id}', [UserExerciseResultController::class, 'getResultDetail']);
    Route::get('/lessons/{lessonId}/exercises', [LessonController::class, 'getExercisesByLesson']);
    Route::get('/exercises/{id}/detail', [LessonController::class, 'getExerciseDetail']);

    // 🧠 Answer flow
    Route::post('/answers', [AnswerController::class, 'store']);
    Route::post('/answers/finalize', [AnswerController::class, 'finalize']);
    Route::delete('/answers/clear', [AnswerController::class, 'clear']);

    // 🛒 Orders
    Route::get('/orders', [OrderController::class, 'getMyOrders']);
    Route::get('/orders/my', [OrderController::class, 'getMyOrders']);
    Route::post('/orders', [OrderController::class, 'createOrder']);
    Route::delete('/orders/{id}', [OrderController::class, 'destroy']);
    Route::post('/payment/confirm', [OrderController::class, 'vnpayReturn']);

    Route::post('/conversations', [ConversationController::class, 'getOrCreateConversation']);
    Route::post('/conversations/send', [ConversationController::class, 'sendMessage']);
    Route::get('/conversations/exercise/{exerciseId}', [ConversationController::class, 'getOrCreateConversationByExercise']);

    Route::post('/placement-tests/start', [PlacementTestController::class, 'start']);
    Route::get('/placement-tests/{id}', [PlacementTestController::class, 'show']);
    Route::post('/placement-tests/{id}/answer', [PlacementTestController::class, 'submitAnswer']);
    Route::post('/placement-tests/{id}/submit', [PlacementTestController::class, 'submitTest']);
    Route::get('/placement-tests/{id}/result', [PlacementTestController::class, 'result']);

    Route::post('/comments', [CommentController::class, 'store']);
    Route::get('/comments', [CommentController::class, 'index']);
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);

    Route::post('/check-writing', [WritingController::class, 'check']);
});


// ==========================
// 🔐 Admin Routes
// ==========================
Route::middleware('auth:sanctum')->group(function () {
    // 📊 Dashboard
    Route::get('/admin/dashboard-data', [DashboardController::class, 'data']);
    Route::get('/admin/revenue-by-date', [DashboardController::class, 'revenueByDate']);
    Route::get('/admin/orders-by-date', [DashboardController::class, 'ordersByDate']);
    Route::post('/admin/users/create', [UserController::class, 'createUser']);
    Route::get('/admin/users/managers', [UserController::class, 'listManagers']); // lấy danh sách
    Route::put('/admin/users/{id}', [UserController::class, 'updateManager']);
    Route::delete('/admin/users/{id}', [UserController::class, 'deleteManager']);
    Route::get('/admin/users/students', [UserController::class, 'listStudents']);
    Route::put('/admin/users/{id}/ban', [UserController::class, 'toggleBanManager']); // đã có thể dùng chung
    Route::get('/admin/users/{id}/courses', [UserController::class, 'getStudentCourseStats']);

 // 📂 Category Admin
 Route::get('/admin/categories', [CategoryAdminController::class, 'index']);
 Route::post('/admin/categories', [CategoryAdminController::class, 'store']);
 Route::put('/admin/categories/{id}', [CategoryAdminController::class, 'update']);
 Route::delete('/admin/categories/{id}', [CategoryAdminController::class, 'destroy']);

    // 📘 Course Admin
    Route::get('/admin/courses', [CourseAdminController::class, 'index']);
    Route::post('/admin/courses', [CourseAdminController::class, 'store']);
    Route::post('/admin/courses/discount', [CourseAdminController::class, 'applyDiscount']);
    Route::put('/admin/courses/discount', [CourseAdminController::class, 'updateDiscount']);
    Route::delete('/admin/courses/discount', [CourseAdminController::class, 'removeDiscount']);
    Route::get('/admin/courses/{id}', [CourseAdminController::class, 'show']);
    Route::put('/admin/courses/{id}', [CourseAdminController::class, 'update']);
    Route::delete('/admin/courses/{id}', [CourseAdminController::class, 'destroy']);

    // 📚 Lesson Admin
    Route::get('/admin/lessons', [LessonAdminController::class, 'index']);
    Route::post('/admin/lessons', [LessonAdminController::class, 'store']);
    Route::get('/admin/lessons/{id}', [LessonAdminController::class, 'show']);
    Route::put('/admin/lessons/{id}', [LessonAdminController::class, 'update']);
    Route::delete('/admin/lessons/{id}', [LessonAdminController::class, 'destroy']);
    Route::put('/admin/lessons/{lessonId}/toggle-trial', [LessonAdminController::class, 'toggleTrial']);


    // 📝 Exercise Admin
    Route::get('/admin/exercises', [ExerciseAdminController::class, 'index']);
    Route::post('/admin/exercises', [ExerciseAdminController::class, 'store']);
    Route::put('/admin/exercises/{id}', [ExerciseAdminController::class, 'update']);
    Route::delete('/admin/exercises/{id}', [ExerciseAdminController::class, 'destroy']);


    // 📦 Order Admin
    Route::get('/admin/orders/dashboard', [OrderAdminController::class, 'dashboard']);
    Route::get('/admin/orders', [OrderAdminController::class, 'index']);
    // Route::post('/admin/orders/{id}/confirm', [OrderAdminController::class, 'confirm']);
    Route::delete('/admin/orders/{id}', [OrderAdminController::class, 'destroy']);
    Route::get('/admin/orders/{id}', [OrderAdminController::class, 'show']);


    Route::get('/admin/teachers', [TeacherController::class, 'index']);
    Route::post('/admin/teachers', [TeacherController::class, 'store']);
    Route::put('/admin/teachers/{id}', [TeacherController::class, 'update']);
    Route::delete('/admin/teachers/{id}', [TeacherController::class, 'destroy']);

    Route::get('/admin/conversations', [ConversationController::class, 'getConversations']);
    Route::get('/admin/conversations/{id}/messages', [ConversationController::class, 'getMessages']);
    Route::post('/admin/conversations/{id}/reply', [ConversationController::class, 'reply']);

    Route::get('/admin/test-versions', [PlacementTestVersionAdminController::class, 'index']);
    Route::post('/admin/test-versions', [PlacementTestVersionAdminController::class, 'store']);
    Route::put('/admin/test-versions/{id}', [PlacementTestVersionAdminController::class, 'update']);
    Route::delete('/admin/test-versions/{id}', [PlacementTestVersionAdminController::class, 'destroy']);


    // ❓ Question Admin
    Route::get('/admin/questions', [QuestionAdminController::class, 'index']);
    Route::post('/admin/questions', [QuestionAdminController::class, 'store']);
    Route::put('/admin/questions/{id}', [QuestionAdminController::class, 'update']);
    Route::delete('/admin/questions/{id}', [QuestionAdminController::class, 'destroy']);
    Route::get('/admin/exercise-parts', [ExercisePartController::class, 'index']);
    Route::get('/admin/passage/{id}', [QuestionAdminController::class, 'getPassageGroup']);
    Route::put('/admin/passage/{id}/update-group', [QuestionAdminController::class, 'updatePassageGroup']);

    Route::get('/admin/question-tests', [QuestionTestAdminController::class, 'index']);
    Route::post('/admin/question-tests', [QuestionTestAdminController::class, 'store']);
    Route::get('/admin/passages/{id}', [QuestionTestAdminController::class, 'getPassageGroup']);
    Route::put('/admin/passages/{id}/update-group', [QuestionTestAdminController::class, 'updatePassageGroup']);
    Route::put('/admin/question-tests/{id}', [QuestionTestAdminController::class, 'update']);
    Route::delete('/admin/question-tests/{id}', [QuestionTestAdminController::class, 'destroy']);

    Route::post('/admin/promos', [PromoController::class, 'store']);    // Thêm mới
    Route::put('/admin/promos/{id}', [PromoController::class, 'update']); // Cập nhật
    Route::delete('/admin/promos/{id}', [PromoController::class, 'destroy']); // Xoá
});
