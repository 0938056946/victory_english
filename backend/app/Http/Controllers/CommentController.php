<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{
    // 📝 Tạo bình luận hoặc trả lời
    public function store(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'commentable_id' => 'required|integer',
            'commentable_type' => 'required|string',
            'parent_id' => 'nullable|integer|exists:comments,id',
        ]);

        $comment = Comment::create([
            'user_id' => Auth::id(),
            'content' => $validated['content'],
            'commentable_id' => $validated['commentable_id'],
            'commentable_type' => $validated['commentable_type'],
            'parent_id' => $validated['parent_id'] ?? null,
        ]);

        return response()->json(['message' => 'Đã tạo bình luận', 'comment' => $comment]);
    }

    // 🔍 Lấy danh sách bình luận theo đối tượng
    public function index(Request $request)
    {
        $request->validate([
            'commentable_id' => 'required|integer',
            'commentable_type' => 'required|string',
            'sort' => 'nullable|in:asc,desc'
        ]);

        $comments = Comment::with([
            'user',
            'repliesRecursive.user', // lồng nhiều cấp
            'repliesRecursive.repliesRecursive.user', // nếu muốn giới hạn cấp (optional)
        ])
            ->where('commentable_id', $request->commentable_id)
            ->where('commentable_type', $request->commentable_type)
            ->whereNull('parent_id') // chỉ bình luận gốc
            ->orderBy('created_at', $request->sort ?? 'desc')
            ->get(); // không cần paginate nếu muốn load toàn bộ cây

        $comments->transform(function ($comment) {
            $comment->replies = $comment->repliesRecursive;
            unset($comment->repliesRecursive);
            return $comment;
        });

        return response()->json([
            'data' => $comments
        ]);
    }

    // Xoá đệ quy tất cả replies lồng nhau
    private function deleteRepliesRecursive($comment)
    {
        foreach ($comment->replies as $reply) {
            $this->deleteRepliesRecursive($reply); // gọi đệ quy xoá con của con
            $reply->delete();
        }
    }

    public function destroy(Comment $comment)
    {
        $user = Auth::user();
        $isOwner = $user->id === $comment->user_id;
        $isAdmin = $user->role === 'admin';

        if (!$isOwner && !$isAdmin) {
            return response()->json([
                'message' => 'Bạn không có quyền xoá bình luận này.'
            ], 403);
        }

        // Xoá đệ quy toàn bộ replies nếu là comment cha hoặc có replies
        $comment->load('replies');
        $this->deleteRepliesRecursive($comment);

        $comment->delete();

        return response()->json([
            'message' => '✅ Bình luận đã được xoá thành công.'
        ]);
    }
}
