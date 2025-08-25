<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\PlacementTestVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\{QuestionTest, Passage, IeltsContent, QuestionOptionTest};

class PlacementTestVersionAdminController extends Controller
{
    /**
     * 📥 Lưu file audio vào thư mục exercises/listening
     */
    private function storeAudioFile($file)
    {
        Log::info('🎧 Đã vào storeAudioFile() với tên file: ' . $file->getClientOriginalName());
        try {
            // 🧾 Lấy tên gốc và extension
            $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $extension = $file->getClientOriginalExtension();
            $safeName = time() . '_' . Str::slug($originalName) . '.' . $extension;

            // 📁 Đường dẫn lưu
            $destinationPath = storage_path('app/public/exercises/listening');
            Log::info("📌 Đường dẫn lưu file: $destinationPath");

            // 📂 Tạo thư mục nếu chưa có
            if (!file_exists($destinationPath)) {
                mkdir($destinationPath, 0755, true);
                Log::warning("📂 [Audio Upload] Chưa có thư mục, đã tạo: $destinationPath");
            } else {
                Log::info("📂 [Audio Upload] Thư mục tồn tại: $destinationPath");
            }

            // 📤 Ghi file
            Log::info("⏳ Đang ghi file: $safeName");
            $file->move($destinationPath, $safeName);
            $fullPath = $destinationPath . '/' . $safeName;
            chmod($fullPath, 0644);

            Log::info("✅ Audio đã lưu vào: $fullPath");

            return $safeName;
        } catch (\Exception $e) {
            Log::error('❌ Lỗi khi lưu file audio:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            throw $e;
        }
    }

    /**
     * 📄 Danh sách tất cả đề test
     */
    public function index()
    {
        $versions = PlacementTestVersion::orderBy('created_at', 'desc')->get();
        return response()->json($versions);
    }

    /**
     * ➕ Tạo mới đề test (có thể kèm file audio)
     */
    public function store(Request $request)
    {
        Log::info('🚀 Đã vào hàm store PlacementTestVersionAdminController');
        // ✅ Validate đầu vào
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'test_type' => 'required|in:toeic,ielts',
            'audio_file' => 'nullable|file|mimes:mp3,wav|max:51200',
            'audio_url' => 'nullable|string|max:255',
        ]);

        $audioUrl = null;

        // ✅ Trường hợp upload file audio
        if ($request->hasFile('audio_file')) {
            try {
                $audioUrl = $this->storeAudioFile($request->file('audio_file'));
            } catch (\Exception $e) {
                return response()->json([
                    'message' => 'The audio file failed to upload.',
                    'errors' => ['audio_file' => [$e->getMessage()]],
                ], 422);
            }

            // ✅ Trường hợp nhập URL thủ công
        } elseif ($request->filled('audio_url')) {
            $url = $request->input('audio_url');

            if (str_starts_with($url, 'http')) {
                $parsed = parse_url($url);
                $path = $parsed['path'] ?? '';
                $filename = basename($path);
                $audioUrl = $filename;
            } else {
                $audioUrl = $url;
            }
        }

        // ✅ Ghi vào CSDL
        $version = PlacementTestVersion::create([
            'title' => $request->title,
            'description' => $request->description,
            'test_type' => $request->test_type,
            'audio_url' => $audioUrl,
        ]);

        return response()->json([
            'message' => 'Tạo đề test thành công',
            'data' => $version,
        ], 201);
    }



    // 📝 3. Cập nhật đề test
    public function update(Request $request, $id)
    {
        $version = PlacementTestVersion::findOrFail($id);

        // ✅ Validate đầu vào
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'test_type' => 'required|in:toeic,ielts',
            'audio_file' => 'nullable|file|mimes:mp3,wav|max:51200',
            'audio_url' => 'nullable|string|max:255',
        ]);

        $audioUrl = $version->audio_url;

        // ✅ Nếu có file audio mới
        if ($request->hasFile('audio_file')) {
            try {
                // ❌ Nếu có file cũ thì xoá (tuỳ chọn)
                if ($audioUrl && Storage::disk('public')->exists('exercises/listening/' . $audioUrl)) {
                    Storage::disk('public')->delete('exercises/listening/' . $audioUrl);
                    Log::info("🧹 Đã xoá file audio cũ: exercises/listening/$audioUrl");
                }

                // ✅ Upload file mới
                $audioUrl = $this->storeAudioFile($request->file('audio_file'));
            } catch (\Exception $e) {
                Log::error('❌ Upload audio thất bại khi cập nhật:', [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);

                return response()->json([
                    'message' => 'The audio file failed to upload.',
                    'errors' => ['audio_file' => [$e->getMessage()]],
                ], 422);
            }

            // ✅ Nếu nhập URL thủ công
        } elseif ($request->filled('audio_url')) {
            $url = $request->input('audio_url');

            if (str_starts_with($url, 'http')) {
                $parsed = parse_url($url);
                $path = $parsed['path'] ?? '';
                $filename = basename($path);
                $audioUrl = $filename;
            } else {
                $audioUrl = $url;
            }
        }

        // ✅ Cập nhật CSDL
        $version->update([
            'title' => $request->title,
            'description' => $request->description,
            'test_type' => $request->test_type,
            'audio_url' => $audioUrl,
        ]);

        return response()->json([
            'message' => 'Cập nhật đề test thành công',
            'data' => $version,
        ]);
    }


    // ❌ 4. Xoá đề test
    public function destroy($id)
    {
        $version = PlacementTestVersion::findOrFail($id);

        // 🔁 Xoá toàn bộ câu hỏi liên quan
        $questions = QuestionTest::where('placement_test_version_id', $version->id)->get();
        foreach ($questions as $q) {
            // 🧹 Xoá file ảnh/audio của câu hỏi nếu có
            if ($q->image_url && Storage::disk('public')->exists("exercises/img/{$q->image_url}")) {
                Storage::disk('public')->delete("exercises/img/{$q->image_url}");
            }

            // 🧹 Xoá options
            $q->options()->delete();

            // 🧹 Nếu có ielts_content_id, kiểm tra có cần xoá
            if ($q->ielts_content_id) {
                $related = QuestionTest::where('ielts_content_id', $q->ielts_content_id)
                    ->where('id', '!=', $q->id)->exists();

                if (!$related) {
                    IeltsContent::where('id', $q->ielts_content_id)->delete();
                }
            }

            $q->delete();
        }

        

        // 🧹 Xoá file audio nếu có
        if ($version->audio_url) {
            $audioPath = 'exercises/listening/' . $version->audio_url;
            if (Storage::disk('public')->exists($audioPath)) {
                Storage::disk('public')->delete($audioPath);
            }
        }

        // ❌ Xoá đề
        $version->delete();

        return response()->json([
            'message' => '✅ Đã xoá toàn bộ đề và dữ liệu liên quan',
        ]);
    }
}
