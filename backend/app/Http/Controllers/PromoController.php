<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Promos;

class PromoController extends Controller
{
    // ✅ Lấy danh sách promo
    public function index()
    {
        $promos = Promos::orderBy('created_at', 'desc')->get();
        return response()->json([
            'success' => true,
            'data' => $promos
        ]);
    }

    // ✅ Thêm mới promo
    public function store(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:255'
        ]);

        $promo = Promos::create([
            'message' => $request->message
        ]);

        return response()->json([
            'success' => true,
            'data' => $promo
        ]);
    }

    // ✅ Cập nhật promo
    public function update(Request $request, $id)
    {
        $request->validate([
            'message' => 'required|string|max:255'
        ]);

        $promo = Promos::findOrFail($id);
        $promo->update([
            'message' => $request->message
        ]);

        return response()->json([
            'success' => true,
            'data' => $promo
        ]);
    }

    // ✅ Xoá promo
    public function destroy($id)
    {
        $promo = Promos::findOrFail($id);
        $promo->delete();

        return response()->json([
            'success' => true,
            'message' => 'Đã xoá promo thành công.'
        ]);
    }
}
