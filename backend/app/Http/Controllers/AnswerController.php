<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Answer;
use App\Models\Question;
use App\Models\UserExerciseResult;

class AnswerController extends Controller
{
    // ✅ Xoá toàn bộ đáp án & kết quả
    public function clear(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        if (!$user) return response()->json(['error' => 'Unauthorized'], 401);

        $exerciseId = $request->query('exercise_id');
        if (!$exerciseId) return response()->json(['error' => 'Missing exercise_id'], 400);

        $deletedAnswers = Answer::where('user_id', $user->id)
            ->whereHas('question', fn($q) => $q->where('exercise_id', $exerciseId))
            ->delete();

        $deletedResults = UserExerciseResult::where('user_id', $user->id)
            ->where('exercise_id', $exerciseId)
            ->delete();

        return response()->json([
            'message' => 'Đã xoá toàn bộ đáp án và kết quả cũ.',
            'deleted_answers' => $deletedAnswers,
            'deleted_results' => $deletedResults,
        ]);
    }

    // ✅ Ghi nhận từng đáp án người dùng
    public function store(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        if (!$user) return response()->json(['error' => 'Unauthorized'], 401);

        $validated = $request->validate([
            'question_id' => 'required|exists:questions,id',
            'user_answer' => 'nullable|string',
        ]);

        if (empty($validated['user_answer'])) {
            Answer::where('user_id', $user->id)
                ->where('question_id', $validated['question_id'])
                ->delete();

            return response()->json([
                'message' => 'Câu hỏi bị bỏ qua, đáp án đã xoá nếu có.'
            ]);
        }

        $question = Question::find($validated['question_id']);
        $answerValue = trim($validated['user_answer']);
        $correctAnswerRaw = $question->correct_answer;
        $isCorrect = false;

        // ✅ MULTIPLE CHOICE
        if ($question->type === 'multiple_choice') {
            $answerValue = strtoupper($answerValue);
            if (!in_array($answerValue, ['A', 'B', 'C', 'D'])) {
                return response()->json(['message' => 'Đáp án không hợp lệ.'], 422);
            }

            // ✅ Nếu đáp án đúng là mảng JSON → lấy phần tử đầu tiên
            if (str_starts_with($correctAnswerRaw, '[')) {
                $correctArray = json_decode($correctAnswerRaw, true);
                $correctAnswer = strtoupper(trim($correctArray[0] ?? ''));
            } else {
                $correctAnswer = strtoupper(trim($correctAnswerRaw));
            }

            $isCorrect = $answerValue === $correctAnswer;
            // ✅ CHECKBOX (cho phép lưu dạng JSON ["B","C"] hoặc chuỗi "B,C")
        } elseif ($question->type === 'checkbox') {
            if (str_starts_with($correctAnswerRaw, '[')) {
                $correctArray = json_decode($correctAnswerRaw, true);
            } else {
                $correctArray = explode(',', $correctAnswerRaw);
            }
            $correctArray = array_map('strtoupper', array_map('trim', $correctArray));
            $userArray = array_map('strtoupper', array_map('trim', explode(',', $answerValue)));

            sort($correctArray);
            sort($userArray);
            $isCorrect = $correctArray === $userArray;

            // ✅ TEXT (nhiều đáp án cách nhau bằng dấu phẩy hoặc mảng JSON)
        } elseif ($question->type === 'text') {
            $normalize = function ($text) {
                $text = strtolower($text);
                $text = preg_replace('/[^\w\s]/u', ' ', $text); // loại bỏ dấu như / , .
                $words = preg_split('/\s+/', trim($text));
                return array_filter($words);
            };
        
            $userWords = $normalize($answerValue);
        
            $correctSets = str_starts_with($correctAnswerRaw, '[')
                ? json_decode($correctAnswerRaw, true)
                : [$correctAnswerRaw];
        
            $isCorrect = false;
        
            foreach ($correctSets as $set) {
                $correctWords = $normalize($set);
        
                // ✅ So sánh: mọi từ trong correct đều có trong user (không cần đúng thứ tự)
                if (empty(array_diff($correctWords, $userWords))) {
                    $isCorrect = true;
                    break;
                }
            }
        }
        $answer = Answer::updateOrCreate(
            [
                'user_id' => $user->id,
                'question_id' => $question->id,
            ],
            [
                'user_answer' => $answerValue,
                'is_correct' => $isCorrect,
                'answered_at' => now(),
            ]
        );

        return response()->json([
            'message' => 'Đáp án đã được cập nhật.',
            'data' => $answer
        ]);
    }

    // ✅ Xoá các đáp án không còn dùng sau khi nộp bài
    public function finalize(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        if (!$user) return response()->json(['error' => 'Unauthorized'], 401);

        $validated = $request->validate([
            'exercise_id' => 'required|integer',
            'answered_question_ids' => 'required|array',
            'answered_question_ids.*' => 'exists:questions,id',
        ]);

        $deleted = Answer::where('user_id', $user->id)
            ->whereHas('question', fn($q) => $q->where('exercise_id', $validated['exercise_id']))
            ->whereNotIn('question_id', $validated['answered_question_ids'])
            ->delete();

        return response()->json([
            'message' => 'Đã xoá các đáp án không làm lại.',
            'deleted_count' => $deleted
        ]);
    }
}
