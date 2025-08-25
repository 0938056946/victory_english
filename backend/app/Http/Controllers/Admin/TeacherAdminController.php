<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Teacher;
use Illuminate\Support\Facades\Validator;

class TeacherAdminController extends Controller
{
    // ✅ Lấy danh sách tất cả giáo viên
    public function index()
    {
        $teachers = Teacher::orderBy('name')->get();

        return response()->json($teachers);
    }

    // ✅ Thêm mới giáo viên
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $teacher = Teacher::create([
            'name' => $request->name,
        ]);

        return response()->json($teacher, 201);
    }

    // ✅ Cập nhật thông tin giáo viên
    public function update(Request $request, $id)
    {
        $teacher = Teacher::find($id);

        if (!$teacher) {
            return response()->json(['error' => 'Không tìm thấy giáo viên'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $teacher->update([
            'name' => $request->name,
        ]);

        return response()->json($teacher);
    }

    // ✅ Xoá giáo viên
    public function destroy($id)
    {
        $teacher = Teacher::find($id);

        if (!$teacher) {
            return response()->json(['error' => 'Không tìm thấy giáo viên'], 404);
        }

        $teacher->delete();

        return response()->json(['message' => 'Đã xoá giáo viên']);
    }
}
