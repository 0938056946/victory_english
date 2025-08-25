<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ConversationController extends Controller
{
    // ✅ Học viên mở khung chat cho bài tập → lấy toàn bộ tin nhắn (nếu có)
    public function getOrCreateConversationByExercise($exerciseId)
    {
        $userId = Auth::id();

        $conversation = Conversation::firstOrCreate([
            'user_id' => $userId,
            'exercise_id' => $exerciseId,
        ]);

        // Lấy tất cả tin nhắn (tăng dần theo thời gian)
        $messages = $conversation->messages()->orderBy('created_at')->get();

        return response()->json([
            'conversation_id' => $conversation->id,
            'messages' => $messages,
        ]);
    }

    // ✅ Gửi tin nhắn (user & admin)
public function sendMessage(Request $request)
{
    $request->validate([
        'exercise_id' => 'required|exists:exercises,id',
        'content' => 'required|string',
    ]);

    $user = Auth::user();

    $conversation = Conversation::firstOrCreate([
        'user_id' => $user->id,
        'exercise_id' => $request->exercise_id,
    ]);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $user->id,
        'sender_type' => ($user->role ?? '') === 'admin' ? 'admin' : 'user',
        'content' => $request->input('content'),
    ]);

    return response()->json([
        'message' => 'Đã gửi tin nhắn',
        'data' => $message,
    ]);
}



    // ✅ Admin gửi tin nhắn trong 1 cuộc trò chuyện có sẵn
    public function reply(Request $request, $id)
    {
        $request->validate([
            'content' => 'required|string',
        ]);

        $conversation = Conversation::findOrFail($id);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => Auth::id(),
            'sender_type' => 'admin',
            'content' => $request->input('content'),

        ]);

        return response()->json([
            'message' => 'Đã gửi phản hồi',
            'data' => $message,
        ]);
    }

    // ✅ Lấy nội dung cuộc trò chuyện + thông tin bài học và khóa học
    public function getMessages($id)
    {
        $conversation = Conversation::with([
            'messages',
            'exercise.lesson.courseLinks.course',
        ])->findOrFail($id);

        $exerciseTitle = $conversation->exercise->title ?? null;
        $courseTitle = optional(
            $conversation->exercise->lesson->courseLinks->first()->course ?? null
        )->title;

        return response()->json([
            'messages' => $conversation->messages,
            'exercise_title' => $exerciseTitle,
            'course_title' => $courseTitle,
        ]);
    }

    // ✅ Admin: lấy danh sách cuộc trò chuyện có tin nhắn mới nhất
    public function getConversations()
    {
        $conversations = Conversation::with([
            'messages' => function ($q) {
                $q->latest()->take(1);
            },
            'user:id,name,avatar'
        ])
        ->latest('updated_at')
        ->get();

        return response()->json($conversations);
    }

    // ✅ Học viên tạo hoặc tiếp tục cuộc trò chuyện theo bài học
    public function getOrCreateConversation(Request $request)
    {
        $request->validate([
            'exercise_id' => 'required|integer|exists:exercises,id',
        ]);

        $conversation = Conversation::firstOrCreate([
            'user_id' => Auth::id(),
            'exercise_id' => $request->exercise_id,
        ]);

        return response()->json($conversation);
    }
}
