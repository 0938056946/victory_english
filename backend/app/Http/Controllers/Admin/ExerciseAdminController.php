<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Exercise;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExerciseAdminController extends Controller
{
    // 📄 Lấy danh sách bài học
    public function index(Request $request)
    {
        $query = Exercise::with('lesson');

        // Nếu lọc theo course_id → phải join bảng trung gian
        if ($request->has('course_id')) {
            $query->whereIn('lesson_id', function ($q) use ($request) {
                $q->select('lesson_id')
                    ->from('course_lesson_links')
                    ->where('course_id', $request->course_id);
            });
        }

        // Nếu lọc theo lesson_id
        if ($request->has('lesson_id')) {
            $query->where('lesson_id', $request->lesson_id);
        }

        return response()->json($query->get());
    }

    // ✅ Xử lý lưu file 

    private function storeFile($file, $folder)
    {
        //Lấy tên gốc của file không bao gồm phần mở rộng (VD: "lesson 1" từ "lesson 1.mp3")
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        //Lấy phần mở rộng (extension) của file
        $extension = $file->getClientOriginalExtension();
        $safeName = time() . '_' . Str::slug($originalName) . '.' . $extension;
//Xây dựng đường dẫn lưu file tuyệt đối dựa vào thư mục truyền vào
        $destinationPath = storage_path('app/public/' . $folder);
        //Nếu thư mục chưa tồn tại thì tạo mới với quyền 0755 (có thể đọc và ghi file)
        if (!file_exists($destinationPath)) {
            mkdir($destinationPath, 0755, true);
        }

        // ⚠️ Ghi thủ công bằng move()
        $file->move($destinationPath, $safeName);

        $fullPath = $destinationPath . '/' . $safeName;
        chmod($fullPath, 0644);

        Log::info("✅ File saved manually to: $fullPath");

        return $safeName;
    }

    // ➕ Thêm mới bài tập
    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'lesson_id' => 'required|exists:lessons,id',
                'title' => 'required|string|max:255',
                'skill' => 'required|in:listening,reading,writing',
                'level' => 'required|in:easy,medium,hard',
                'description' => 'nullable|string',
                'audio_file' => 'nullable|file|mimes:mp3,wav',
                'resource_file' => 'nullable|file|mimes:pdf',
                'video_lesson_file' => 'nullable|file|mimes:mp4,mov,avi',
            ]);

            // 🎵 Audio
            $data['audio_url'] = $request->hasFile('audio_file')
                ? $this->storeFile($request->file('audio_file'), 'exercises/listening')
                : null;

            $data['resource_url'] = $request->hasFile('resource_file')
                ? $this->storeFile($request->file('resource_file'), 'exercises')
                : null;

            $data['video_lesson'] = $request->hasFile('video_lesson_file')
                ? $this->storeFile($request->file('video_lesson_file'), 'exercises/video')
                : null;

            $exercise = Exercise::create($data);

            return response()->json($exercise, 201);
        } catch (\Exception $e) {
            Log::error('❌ Lỗi khi tạo bài tập: ' . $e->getMessage());
            return response()->json(['error' => true, 'message' => $e->getMessage()], 500);
        }
    }

    // ✏️ Cập nhật bài tập
    public function update(Request $request, $id)
    {
        try {

            $exercise = Exercise::findOrFail($id);

            $data = $request->validate([
                'lesson_id' => 'required|exists:lessons,id',
                'title' => 'required|string|max:255',
                'skill' => 'required|in:listening,reading,writing',
                'level' => 'required|in:easy,medium,hard',
                'description' => 'nullable|string',
                'audio_file' => 'nullable|file|mimes:mp3,wav',
                'resource_file' => 'nullable|file|mimes:pdf',
                'video_lesson_file' => 'nullable|file|mimes:mp4,mov,avi',
            ]);

            // 🎵 Audio mới
            if ($request->hasFile('audio_file')) {
                if ($exercise->audio_url && Storage::disk('public')->exists('exercises/listening/' . $exercise->audio_url)) {
                    Storage::disk('public')->delete('exercises/listening/' . $exercise->audio_url);
                }
                $data['audio_url'] = $this->storeFile($request->file('audio_file'), 'exercises/listening');
            }

            // 📄 PDF mới
            if ($request->hasFile('resource_file')) {
                if ($exercise->resource_url && Storage::disk('public')->exists('exercises/' . $exercise->resource_url)) {
                    Storage::disk('public')->delete('exercises/' . $exercise->resource_url);
                }
                $data['resource_url'] = $this->storeFile($request->file('resource_file'), 'exercises');
            }

            // 🎬 Video mới
            if ($request->hasFile('video_lesson_file')) {
                if ($exercise->video_Lesson && Storage::disk('public')->exists('exercises/video/' . $exercise->video_Lesson)) {
                    Storage::disk('public')->delete('exercises/video/' . $exercise->video_Lesson);
                }
                $data['video_lesson'] = $this->storeFile($request->file('video_lesson_file'), 'exercises/video');
            }

            $exercise->update($data);

            return response()->json($exercise);
        } catch (\Exception $e) {
            Log::error('❌ Lỗi khi cập nhật bài tập: ' . $e->getMessage());
            return response()->json(['error' => true, 'message' => $e->getMessage()], 500);
        }
    }


    // 🗑️ Xoá bài tập
    public function destroy($id)
    {
        $exercise = Exercise::findOrFail($id);

        if ($exercise->audio_url && Storage::disk('public')->exists('exercises/listening/' . $exercise->audio_url)) {
            Storage::disk('public')->delete('exercises/listening/' . $exercise->audio_url);
        }

        if ($exercise->resource_url && Storage::disk('public')->exists('exercises/' . $exercise->resource_url)) {
            Storage::disk('public')->delete('exercises/' . $exercise->resource_url);
        }

        if ($exercise->video_Lesson && Storage::disk('public')->exists('exercises/video/' . $exercise->video_Lesson)) {
            Storage::disk('public')->delete('exercises/video/' . $exercise->video_Lesson);
        }

        $exercise->delete();

        return response()->json(['message' => '✅ Đã xóa bài tập']);
    }
}

// Nghiệp vụ chính
// 1. ✅ Tạo bài tập mới (store)
// Quản trị viên nhập tiêu đề, kỹ năng (skill), độ khó (level), mô tả và gán bài tập vào một bài học cụ thể.

// Có thể đính kèm tệp đa phương tiện như:

// 🎧 Audio (MP3/WAV) → dùng cho bài nghe.

// 📄 Tài liệu PDF → dùng để hướng dẫn hoặc đọc.

// 🎬 Video (MP4/MOV/AVI) → dùng cho video bài giảng.

// Hệ thống sẽ lưu trữ các file này trong thư mục storage/app/public/exercises/... một cách an toàn.

// 2. ✏️ Chỉnh sửa bài tập (update)
// Quản trị viên có thể cập nhật toàn bộ thông tin bài tập.

// Nếu có tệp mới, hệ thống sẽ tự động xoá file cũ khỏi server trước khi lưu file mới, đảm bảo không tồn tại file rác.

// 3. 🗑️ Xoá bài tập (destroy)
// Xoá bài tập khỏi database.

// Đồng thời, các tệp đính kèm (audio, pdf, video) cũng được xóa khỏi bộ nhớ, đảm bảo không tốn dung lượng lưu trữ.

// 4. 📄 Xem và lọc danh sách bài tập (index)
// Có thể lọc bài tập theo khóa học hoặc theo bài học cụ thể.

// Mỗi bài tập hiển thị rõ các thông tin:

// Tên bài tập

// Kỹ năng: Listening / Reading / Writing

// Mức độ: Easy / Medium / Hard

// Link nghe audio, xem PDF hoặc video (nếu có)

// Bảng danh sách có các nút sửa, xoá và hiệu ứng mượt mà để dễ thao tác.

