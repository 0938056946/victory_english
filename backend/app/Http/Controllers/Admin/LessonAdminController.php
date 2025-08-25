<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Lesson;
use App\Models\Course;
use Illuminate\Support\Facades\DB;

class LessonAdminController extends Controller
{
    //trả về dữ liệu
    public function index(Request $request)
    {
        //kiiẻm tra dữ liệu đầu vào lấy những cái cần thiết
        $query = Lesson::select(
                'lessons.*',
                'courses.id as course_id',
                'courses.title as course_title',
                'courses.slug as course_slug',
                'course_lesson_links.expected_score',
                'course_lesson_links.is_trial',
                'course_lesson_links.is_checkpoint',
                'course_lesson_links.order as lesson_order',
                'course_lesson_links.is_final', // ✅ Thêm dòng này

                
            )

            //xác định bài học thuộc khóa nào
            ->leftJoin('course_lesson_links', 'lessons.id', '=', 'course_lesson_links.lesson_id')
            //lấy thông tin của khóa học
            ->leftJoin('courses', 'courses.id', '=', 'course_lesson_links.course_id');

        if ($request->has('course_id')) {
            //sẽ lọc kết quả chỉ lấy bài học (lessons) thuộc khóa học
            $query->where('courses.id', $request->course_id);
        }

        $lessons = $query->orderBy('course_lesson_links.order', 'asc')->get()->map(function ($lesson) {
            $lesson->course = [
                'id' => $lesson->course_id,
                'title' => $lesson->course_title,
                'slug' => $lesson->course_slug,
            ];

            //Xoá các biến tạm
            unset($lesson->course_id, $lesson->course_title, $lesson->course_slug);
            //ép kiểu cho các trước is_trial....
            $lesson->is_trial = (bool) $lesson->is_trial;
            $lesson->is_checkpoint = (bool) $lesson->is_checkpoint;
            $lesson->order = $lesson->lesson_order;
            $lesson->is_final = (bool) $lesson->is_final;

            unset($lesson->lesson_order);
            return $lesson;
        });

        return response()->json($lessons);
    }
//trả về chi tiết của 1 bài học
    public function show($id)
    {
        $lesson = Lesson::findOrFail($id);

        $link = DB::table('course_lesson_links')
            ->where('lesson_id', $id)
            ->first();

        if ($link) {
            $lesson->course_id = $link->course_id;
            $lesson->expected_score = $link->expected_score;
            $lesson->is_trial = (bool) $link->is_trial;
            $lesson->is_checkpoint = (bool) $link->is_checkpoint;
            $lesson->order = $link->order;
            $lesson->is_final = (bool) $link->is_final;

        }

        return response()->json($lesson);
    }
//thêm
    public function store(Request $request)
    {
        //tìm khóa học cần gắng vào bài học
        $course = Course::findOrFail($request->course_id);
    
        $rules = [
            'course_id'     => 'required|exists:courses,id',
            'lesson_id'     => 'nullable|exists:lessons,id',
            'title'         => 'nullable|string|max:255',
            'content'       => 'nullable|string',
            'status'        => 'nullable|string',
            'is_trial'      => 'nullable|boolean',
            'is_checkpoint' => 'nullable|boolean',
            'is_final'      => 'nullable|boolean',
            'order'         => 'nullable|integer|min:1',
        ];
    
        if ($course->slug === 'ielts') {
            $rules['expected_score'] = 'nullable|numeric|min:0|max:1000';
        } elseif ($course->slug === 'toeic') {
            $rules['expected_score'] = 'nullable|integer|min:0|max:1000';
        }
    //kiểm tra dữ liệu hợp lệ
        $request->validate($rules);
    //nếu order không nhập thì max+1
        $maxOrder = DB::table('course_lesson_links')
            ->where('course_id', $request->course_id)
            ->max('order');
    
        $insertOrder = $request->order ?? ($maxOrder ? $maxOrder + 1 : 1);
    
        // Dời các bài học phía sau xuống 1 nếu chèn vào giữa
        DB::table('course_lesson_links')
            ->where('course_id', $request->course_id)
            ->where('order', '>=', $insertOrder)
            ->increment('order');
    
        // Nếu gắn lesson có sẵn
        if ($request->filled('lesson_id')) {
            DB::table('course_lesson_links')->insert([
                'course_id'      => $request->course_id,
                'lesson_id'      => $request->lesson_id,
                'expected_score' => $request->expected_score ?? null,
                'is_trial'       => $request->is_trial ?? false,
                'is_checkpoint'  => $request->is_checkpoint ?? false,
                'order'          => $insertOrder,
                'is_final'       => $request->is_final ?? false,
            ]);
    
            return response()->json(Lesson::find($request->lesson_id), 201);
        }
    
        // Nếu tạo mới lesson
        $lesson = Lesson::create([
            'title'   => $request->title,
            'content' => $request->content,
            'status'  => $request->status ?? 'not_started',
        ]);
    
        DB::table('course_lesson_links')->insert([
            'course_id'      => $request->course_id,
            'lesson_id'      => $lesson->id,
            'expected_score' => $request->expected_score ?? null,
            'is_trial'       => $request->is_trial ?? false,
            'is_checkpoint'  => $request->is_checkpoint ?? false,
            'order'          => $insertOrder,
            'is_final'       => $request->is_final ?? false,
        ]);
    
        return response()->json($lesson, 201);
    }
    
    public function update(Request $request, $id)
    {
        $lesson = Lesson::findOrFail($id);
        $course = Course::findOrFail($request->course_id);
    
        $rules = [
            'title'         => 'required|string|max:255',
            'content'       => 'nullable|string',
            'course_id'     => 'required|exists:courses,id',
            'is_trial'      => 'nullable|boolean',
            'is_checkpoint' => 'nullable|boolean',
            'order'         => 'nullable|integer|min:1',
            'is_final'      => 'nullable|boolean',
        ];
    
        if ($course->slug === 'ielts') {
            $rules['expected_score'] = 'nullable|numeric|min:0|max:1000';
        } elseif ($course->slug === 'toeic') {
            $rules['expected_score'] = 'nullable|integer|min:0|max:1000';
        }
    
        $data = $request->validate($rules);
    
        $lesson->update([
            'title'   => $data['title'],
            'content' => $data['content'],
        ]);
    
        // Lấy thông tin order cũ
        $existingLink = DB::table('course_lesson_links')
            ->where('course_id', $data['course_id'])
            ->where('lesson_id', $lesson->id)
            ->first();
    
        $oldOrder = $existingLink->order ?? null;   
        $newOrder = $data['order'] ?? $oldOrder ?? 1;
    
        if ($oldOrder && $newOrder && $oldOrder != $newOrder) {
            if ($newOrder < $oldOrder) {
                // Di chuyển lên: shift các bài trong khoảng [new, old-1] lên 1
                DB::table('course_lesson_links')
                    ->where('course_id', $data['course_id'])
                    ->whereBetween('order', [$newOrder, $oldOrder - 1])
                    ->increment('order');
            } elseif ($newOrder > $oldOrder) {
                // Di chuyển xuống: shift các bài trong khoảng [old+1, new] xuống 1
                DB::table('course_lesson_links')
                    ->where('course_id', $data['course_id'])
                    ->whereBetween('order', [$oldOrder + 1, $newOrder])
                    ->decrement('order');
            }
        }
  //cập nhật thôg tin liên kết  
        DB::table('course_lesson_links')->updateOrInsert(
            [
                'course_id' => $data['course_id'],
                'lesson_id' => $lesson->id,
            ],
            [
                'expected_score' => $request->expected_score ?? null,
                'is_trial'       => $request->is_trial ?? false,
                'is_checkpoint'  => $request->is_checkpoint ?? false,
                'order'          => $newOrder,
                'is_final'       => $request->is_final ?? false,
            ]
        );
    
        return response()->json($lesson);
    }
    
    public function destroy(Request $request, $lessonId)
    {
        $courseId = $request->query('course_id');

        DB::table('course_lesson_links')
            ->where('course_id', $courseId)
            ->where('lesson_id', $lessonId)
            ->delete();

        $stillLinked = DB::table('course_lesson_links')
            ->where('lesson_id', $lessonId)
            ->exists();

        if (!$stillLinked) {
            Lesson::findOrFail($lessonId)->delete();
        }

        return response()->json(['message' => '✅ Đã xóa bài học khỏi khóa học']);
    }

    public function toggleTrial($lessonId, Request $request)
    {
        $courseId = $request->input('course_id');

        $link = DB::table('course_lesson_links')
            ->where('lesson_id', $lessonId)
            ->where('course_id', $courseId)
            ->first();

        if (!$link) {
            return response()->json(['message' => 'Không tìm thấy bài học trong khóa học'], 404);
        }

        $newValue = !$link->is_trial;

        DB::table('course_lesson_links')
            ->where('lesson_id', $lessonId)
            ->where('course_id', $courseId)
            ->update(['is_trial' => $newValue]);

        return response()->json(['message' => 'Đã cập nhật trạng thái học thử', 'is_trial' => $newValue]);
    }

    public function toggleCheckpoint($lessonId, Request $request)
    {
        //lấy course_id
        $courseId = $request->input('course_id');

        $link = DB::table('course_lesson_links')
            ->where('lesson_id', $lessonId)
            ->where('course_id', $courseId)
            ->first();

        if (!$link) {
            return response()->json(['message' => 'Không tìm thấy bài học trong khóa học'], 404);
        }

        $newValue = !$link->is_checkpoint;

        DB::table('course_lesson_links')
            ->where('lesson_id', $lessonId)
            ->where('course_id', $courseId)
            ->update(['is_checkpoint' => $newValue]);

        return response()->json(['message' => 'Đã cập nhật trạng thái checkpoint', 'is_checkpoint' => $newValue]);
    }
}

//  Nghiệp vụ chính
// ✅ Tạo mới bài học hoặc gắn bài học vào khóa học

// Quản trị viên có thể tạo một bài học mới hoặc lấy một bài học đã có và đưa vào khóa học bất kỳ.

// Khi gắn vào, hệ thống sẽ lưu thêm các thuộc tính: điểm mục tiêu (expected_score), thứ tự hiển thị (order), và các trạng thái như học thử, checkpoint, bài cuối khóa.

// 📝 Chỉnh sửa nội dung bài học

// Quản trị viên có thể cập nhật tiêu đề, nội dung bài học, điểm mục tiêu, trạng thái thử nghiệm, checkpoint, v.v.

// Khi thay đổi thứ tự bài học, hệ thống sẽ tự động cập nhật lại vị trí các bài còn lại để giữ đúng trình tự khóa học.

// 🔁 Bật/tắt các trạng thái đặc biệt của bài học

// Học thử (is_trial): giúp học viên trải nghiệm miễn phí một phần khóa học trước khi mua.

// Checkpoint (is_checkpoint): là bài đánh giá giữa khóa để kiểm tra tiến độ học viên.

// Bài cuối khóa (is_final): là bài kiểm tra tổng kết, thường dùng để đánh giá trình độ đầu ra.

// 🗑️ Xoá bài học khỏi khóa học

// Quản trị viên có thể xoá một bài học ra khỏi khóa học. Nếu bài đó không còn liên kết với khóa nào khác, hệ thống sẽ xoá hoàn toàn khỏi cơ sở dữ liệu.

// 📄 Xem danh sách bài học theo từng khóa học

// Có thể lọc danh sách bài học theo từng khóa.

// Danh sách hiển thị đầy đủ: tên, điểm, trạng thái, nội dung rút gọn, thứ tự, và các nút thao tác.