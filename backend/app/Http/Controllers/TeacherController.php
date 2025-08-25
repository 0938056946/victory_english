<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TeacherController extends Controller
{
    /**
     * Lấy danh sách giáo viên (tên + avatar URL đầy đủ).
     */
    public function index()
    {
        $teachers = Teacher::select('id', 'name', 'avatar')->get();

        // Gắn URL ảnh đầy đủ
        foreach ($teachers as $teacher) {
            $teacher->avatar = $teacher->avatar
                ? asset('storage/teacher/' . $teacher->avatar)
                : null;
        }

        return response()->json([
            'success' => true,
            'data' => $teachers,
        ]);
    }

    /**
     * Lấy chi tiết 1 giáo viên theo ID.
     */
    public function show($id)
    {
        $teacher = Teacher::find($id);

        if (!$teacher) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy giáo viên',
            ], 404);
        }

        // Gắn URL ảnh
        $teacher->avatar = $teacher->avatar
            ? asset('storage/teacher/' . $teacher->avatar)
            : null;

        return response()->json([
            'success' => true,
            'data' => $teacher,
        ]);
    }
}
