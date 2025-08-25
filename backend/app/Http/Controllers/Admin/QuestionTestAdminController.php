<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\QuestionTest;
use App\Models\Passage;
use App\Models\QuestionOptionTest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Models\IeltsContent;


class QuestionTestAdminController extends Controller
{
    public function index(Request $request)
    {
        $placement_test_version_id = $request->query('placement_test_version_id');

        $questionTests = QuestionTest::with(['options', 'passage', 'exercisePart', 'ieltsContent'])
            ->when($placement_test_version_id, fn($q) => $q->where('placement_test_version_id', $placement_test_version_id))
            ->orderBy('order')
            ->get();

        return response()->json($questionTests);
    }

    /**
     * Tạo mới câu hỏi test đầu vào
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'placement_test_version_id' => 'required|exists:placement_test_versions,id',
            'exercise_part_id' => 'required|exists:exercise_parts,id',
            'is_passage' => 'nullable|boolean',
            'type' => 'nullable|in:multiple_choice,text,checkbox',
            'test_type' => 'nullable|in:toeic,ielts',
            'skill' => 'nullable|in:listening,reading',
            'question_text' => 'nullable|string',
            'correct_answer' => 'nullable|string',
            'explanation' => 'nullable|string',
            'order' => 'nullable|integer',
            'image_file' => 'nullable|file|mimes:jpg,jpeg,png',
            'passage_content' => 'nullable|string',
            'passage_image' => 'nullable|file|mimes:jpg,jpeg,png',
            'ielts_content' => 'nullable|string',
            'ielts_content_id' => 'nullable|integer|exists:ielts_contents,id',

        ]);

        $data['test_type'] = $request->input('test_type');
        $data['skill'] = $request->input('skill');
        $type = $request->input('type') ?? 'multiple_choice';
        $data['type'] = $request->input('type') ?? 'multiple_choice';

        // if (!$request->boolean('is_passage') && empty($data['question_text']) && !$request->hasFile('image_file')) {
        //     return response()->json(['message' => 'Phải có nội dung hoặc ảnh cho câu hỏi.'], 422);
        // }

        if (
            $data['test_type'] === 'ielts' &&
            $type === 'text' &&
            $request->filled('ielts_content')
        ) {
            $ieltsContent = IeltsContent::create([
                'content' => $request->input('ielts_content'),
            ]);
            $data['ielts_content_id'] = $ieltsContent->id;
        }

        if ($request->hasFile('image_file')) {
            $filename = $request->file('image_file')->store('exercises/img', 'public');
            $data['image_url'] = basename($filename);
        }
        // ========== PASSAGE ==========
        if ($request->boolean('is_passage')) {
            if (!$request->filled('passage_content') && !$request->hasFile('passage_image')) {
                return response()->json(['message' => 'Phải có nội dung đoạn văn hoặc ảnh.'], 422);
            }

            $subQuestions = json_decode($request->input('sub_questions'), true);
            if (!is_array($subQuestions) || count($subQuestions) === 0) {
                return response()->json(['message' => 'Phải có ít nhất 1 câu hỏi con.'], 422);
            }

            $passageData = [
                'content' => $request->input('passage_content'),
                'placement_test_version_id' => $data['placement_test_version_id'],
                'exercise_part_id' => $data['exercise_part_id'],
            ];

            if ($request->hasFile('passage_image')) {
                $filename = $request->file('passage_image')->store('exercises/img', 'public');
                $passageData['image_url'] = basename($filename);
            }

            $passage = Passage::create($passageData);
            $data['passage_id'] = $passage->id;

            foreach ($subQuestions as $index => $sub) {
                // $questionText = $sub['question_text'] ?? $sub['content'] ?? null;

                $subType = isset($sub['type']) && in_array($sub['type'], ['text', 'checkbox', 'multiple_choice'])
                ? $sub['type']
                : 'multiple_choice';
                // if (empty($questionText)) continue;

                if ($subType === 'text' && empty($sub['correct_answer'])) continue;

                if ($subType === 'multiple_choice' && empty($sub['correct_answer'])) continue;

                if ($subType === 'checkbox') {
                    if (empty($sub['correct_answer']) || !is_array($sub['correct_answer']) || count($sub['correct_answer']) < 2) {
                        continue;
                    }
                }
                $correct = json_encode((array) $sub['correct_answer']);

                $subQ = [
                    'placement_test_version_id' => $data['placement_test_version_id'],
                    'exercise_part_id' => $data['exercise_part_id'],
                    'question_text' => $sub['question_text'],
                    'correct_answer' => $correct,
                    'explanation' => $sub['explanation'] ?? '',
                    'order' => $sub['order'] ?? ($index + 1),
                    'passage_id' => $data['passage_id'],
                    'test_type' => $data['test_type'],
                    'skill' => $data['skill'] ?? null,
                    'type' => $subType,
                ];

                if (isset($data['ielts_content_id'])) {
                    $subQ['ielts_content_id'] = $data['ielts_content_id'];
                }

                $subQuestion = QuestionTest::create($subQ);

                if ($subType !== 'text' && !empty($sub['options']) && is_array($sub['options'])) {
                    foreach ($sub['options'] as $label => $text) {
                        if (!empty($text)) {
                            QuestionOptionTest::create([
                                'question_test_id' => $subQuestion->id,
                                'label' => $label,
                                'content' => $text,
                            ]);
                        }
                    }
                }
            }


            $firstQuestion = QuestionTest::where('passage_id', $passage->id)
                ->with(['options', 'exercisePart', 'ieltsContent'])
                ->first();

            return response()->json($firstQuestion, 201);
        }

        // ========== TEXT ==========
        if ($type === 'text') {
            $data['correct_answer'] = json_encode(json_decode($data['correct_answer'], true));
            $question = QuestionTest::create($data);
            return response()->json($question->load(['exercisePart', 'ieltsContent']), 201);
        }

        // ========== MULTIPLE_CHOICE / CHECKBOX =========
         $options = json_decode($request->input('options'), true) ?? [];

         // ✅ Đảm bảo correct_answer luôn là mảng
         $correctRaw = $request->input('correct_answer');
         $correctAnswerArr = [];
 
         if (is_array($correctRaw)) {
             $correctAnswerArr = $correctRaw;
         } else {
             $decoded = json_decode($correctRaw ?? '[]', true);
             if (is_array($decoded)) {
                 $correctAnswerArr = $decoded;
             } elseif (is_string($correctRaw) && strlen($correctRaw) === 1) {
                 // Trường hợp là 1 ký tự: "A", "B",...
                 $correctAnswerArr = [$correctRaw];
             }
         }
 
         // ✅ Lấy danh sách label đã nhập (bất kể text có rỗng hay không)
         $availableLabels = collect($options)->pluck('label')->toArray();
 
         // ✅ Kiểm tra: ít nhất 1 đáp án đúng hợp lệ
         $validCorrectAnswers = array_intersect($correctAnswerArr, $availableLabels);
         if (count($validCorrectAnswers) === 0) {
             return response()->json(['message' => 'Phải chọn ít nhất 1 đáp án đúng.'], 422);
         }
 

        $data['correct_answer'] = json_encode($correctAnswerArr);
        $question = QuestionTest::create($data);

        foreach ($options as $opt) {
            if (!empty($opt['content'])) {
                QuestionOptionTest::create([
                    'question_test_id' => $question->id,
                    'label' => $opt['label'],
                    'content' => $opt['content'],
                ]);
            }
        }

        return response()->json($question->load(['options', 'exercisePart', 'ieltsContent']), 201);
    }




    /**
     * Cập nhật câu hỏi test đầu vào
     */
    public function update(Request $request, $id)
    {
        $question = QuestionTest::findOrFail($id);

        $data = $request->validate([
            'placement_test_version_id' => 'required|exists:placement_test_versions,id',
            'exercise_part_id' => 'required|exists:exercise_parts,id',
            'question_text' => 'nullable|string',
            'correct_answer' => 'nullable|string',
            'explanation' => 'nullable|string',
            'order' => 'nullable|integer',
            'image_file' => 'nullable|file|mimes:jpg,jpeg,png',
            'remove_image' => 'nullable|boolean',
            'ielts_content' => 'nullable|string',
            'ielts_content_id' => 'nullable|exists:ielts_contents,id',
            'options' => 'nullable|string',
            'type' => 'required|in:multiple_choice,checkbox,text',
            'test_type' => 'required|in:toeic,ielts',
        ]);

        // ✅ Cập nhật type nếu được thay đổi
        if ($request->filled('type')) {
            $question->type = $data['type'];
        }

        $question->test_type = $data['test_type']; $question->placement_test_version_id = $data['placement_test_version_id'];
        $question->skill = $request->input('skill');

        // ✅ Xử lý xoá ảnh nếu có yêu cầu
        if ($request->boolean('remove_image') && $question->image_url) {
            Storage::delete('public/exercises/img/' . $question->image_url);
            $question->image_url = null;
        }

        // ✅ Xử lý ảnh mới
        if ($request->hasFile('image_file')) {
            if ($question->image_url) {
                Storage::delete('public/exercises/img/' . $question->image_url);
            }
            $filename = $request->file('image_file')->store('exercises/img', 'public');
            $data['image_url'] = basename($filename);
        }

        // ✅ Cập nhật IELTS content nếu là câu hỏi tự luận
        if ($question->type === 'text' && $request->filled('ielts_content')) {
            if ($request->filled('ielts_content_id')) {
                $ielts = IeltsContent::find($request->input('ielts_content_id'));
                if ($ielts) {
                    $ielts->update(['content' => $request->input('ielts_content')]);
                    $question->ielts_content_id = $ielts->id;
                }
            } else {
                $new = IeltsContent::create(['content' => $request->input('ielts_content')]);
                $question->ielts_content_id = $new->id;
            }
        }

        // ✅ Cập nhật correct_answer
        $correctRaw = $request->input('correct_answer');
        $correctArr = [];

        if (is_array($correctRaw)) {
            $correctArr = $correctRaw;
        } else {
            $decoded = json_decode($correctRaw ?? '[]', true);
            if (is_array($decoded)) {
                $correctArr = $decoded;
            } elseif (is_string($correctRaw) && strlen($correctRaw) === 1) {
                $correctArr = [$correctRaw];
            }
        }

        if ($question->type === 'checkbox' && count($correctArr) < 2) {
            return response()->json(['message' => 'Checkbox phải có ít nhất 2 đáp án đúng.'], 422);
        }
        $data['correct_answer'] = json_encode($correctArr);
        // Nếu là checkbox → ít nhất 2 đáp án đúng
        if (in_array($question->type, ['multiple_choice', 'checkbox'])) {
            $options = json_decode($request->input('options'), true) ?? [];

            // Danh sách các label đã nhập
            $availableLabels = collect($options)->pluck('label')->toArray();

            // Phải có ít nhất 1 đáp án đúng khớp label
            $validCorrectAnswers = array_intersect($correctArr, $availableLabels);
            if (count($validCorrectAnswers) === 0) {
                return response()->json(['message' => 'Phải chọn ít nhất 1 đáp án đúng.'], 422);
            }

            foreach ($options as $opt) {
                if (isset($opt['label'])) {
                    QuestionOptionTest::updateOrCreate(
                        [
                            'question_test_id' => $question->id,
                            'label' => $opt['label'],
                        ],
                        [
                            'content' => $opt['content']
                        ]
                    );
                }
            }

            // ✅ Xoá các option không còn tồn tại
            $currentLabels = collect($options)->pluck('label')->toArray();
            QuestionOptionTest::where('question_test_id', $question->id)
                ->whereNotIn('label', $currentLabels)
                ->delete();
        } else {
            // ✅ Nếu là câu tự luận → xoá hết options cũ
            QuestionOptionTest::where('question_test_id', $question->id)->delete();
        }

        $question->update($data);
        return response()->json(
            $question->fresh(['options', 'exercisePart', 'ieltsContent']),
            200
        );
    }

    public function destroy($id)
    {
        $question = QuestionTest::findOrFail($id);

        // Xoá tất cả options liên quan
        $question->options()->delete();

        // Xoá câu hỏi
        $question->delete();

        return response()->json([
            'message' => 'Đã xoá câu hỏi thành công'
        ]);
    }
    public function getPassageGroup($passageId)
    {
        $passage = Passage::findOrFail($passageId);

        $questions = QuestionTest::with(['options', 'ieltsContent']) // <- THÊM ieltsContent
            ->where('passage_id', $passageId)
            ->orderBy('order')
            ->get();

        return response()->json([
            'passage_id' => $passage->id,
            'passage_content' => $passage->content,
            'passage_image' => $passage->image_url,
            'exercise_part_id' => $passage->exercise_part_id,
            'test_type' => $questions->first()->test_type ?? null,
            'skill' => $questions->first()->skill ?? null,
            'ielts_content' => optional($questions->first()->ieltsContent)->content ?? null, // ✅ THÊM DÒNG NÀY
            'ielts_content_id' => optional($questions->first()->ieltsContent)->id ?? null,   // id 🆕
            'questions' => $questions->map(function ($q) {
                return [
                    'id' => $q->id,
                    'order' => $q->order,
                    'question_text' => $q->question_text,
                    'correct_answer' => $q->correct_answer,
                    'explanation' => $q->explanation,
                    'type' => $q->type,
                    'options' => [
                        'A' => optional($q->options->firstWhere('label', 'A'))->content ?? '',
                        'B' => optional($q->options->firstWhere('label', 'B'))->content ?? '',
                        'C' => optional($q->options->firstWhere('label', 'C'))->content ?? '',
                        'D' => optional($q->options->firstWhere('label', 'D'))->content ?? '',
                    ],

                ];
            }),
        ]);
    }

    public function updatePassageGroup(Request $request, $id)
    {
        $passage = Passage::findOrFail($id);
        $data = $request->validate([
            'placement_test_version_id' => 'required|exists:placement_test_versions,id',
            'exercise_part_id' => 'required|exists:exercise_parts,id',
            'passage_content' => 'nullable|string',
            'passage_image' => 'nullable|file|mimes:jpg,jpeg,png',
            'test_type' => 'required|in:toeic,ielts',
            'skill' => 'nullable|in:listening,reading',
            'type' => 'nullable|in:multiple_choice,text',
            'ielts_content_id' => 'nullable|integer|exists:ielts_contents,id',
            'sub_questions' => 'required|json',
            'remove_passage_image' => 'nullable|boolean',
        ]);

        $data['ielts_content'] = $request->input('ielts_content');
        $data['ielts_content_id'] = $request->input('ielts_content_id');

        // Cập nhật nội dung passage
        $passage->exercise_part_id = $data['exercise_part_id'];
        $passage->content = $data['passage_content'] ?? $passage->content;
       
        if ($request->boolean('remove_passage_image') && $passage->image_url) {
            Storage::delete('public/exercises/img/' . $passage->image_url);
            $passage->image_url = null;
        }

        if ($request->hasFile('passage_image')) {
            if ($passage->image_url) {
                Storage::delete('public/exercises/img/' . $passage->image_url);
            }
            $filename = $request->file('passage_image')->store('exercises/img', 'public');
            $passage->image_url = basename($filename);
        }

        $passage->save();

         // 1. Tạo danh sách ID câu hỏi từ client gửi lên
         $subQuestions = json_decode($data['sub_questions'], true);
         $subIds = collect($subQuestions)->pluck('id')->filter()->toArray();
         Log::info('SUB_IDS:', $subIds);
         
         // 2. Xoá những câu hỏi cũ không nằm trong danh sách ID đó
         $oldQuestions = QuestionTest::where('passage_id', $passage->id)->get();
         foreach ($oldQuestions as $q) {
             if (!in_array($q->id, $subIds)) {
                 $q->options()->delete();
                 $q->delete();
             }
         }
        // IELTS content nếu là bài đọc
        $ieltsContentId = null;
        if (
            $data['test_type'] === 'ielts' &&
            ($data['type'] ?? '') === 'text' &&
            !empty($data['ielts_content'])
        ) {
            if (!empty($data['ielts_content_id'])) {
                $existing = IeltsContent::find($data['ielts_content_id']);
                if ($existing) {
                    $existing->update(['content' => $data['ielts_content']]);
                    $ieltsContentId = $existing->id;
                }
            } else {
                $ieltsContent = IeltsContent::create([
                    'content' => $data['ielts_content'],
                ]);
                $ieltsContentId = $ieltsContent->id;
            }
        }

        // Parse sub_questions
        $subQuestions = json_decode($data['sub_questions'], true);
        if (!is_array($subQuestions)) {
            return response()->json(['message' => 'sub_questions không hợp lệ'], 422);
        }

        

        // Duyệt từng sub-question
        foreach ($subQuestions as $index => $sub) {
            if (!isset($sub['correct_answer'])) continue;

            $type = $sub['type'] ?? 'multiple_choice';
            $correctAnswer = $sub['correct_answer'];

              // ✅ Đảm bảo correct_answer luôn là mảng cho mọi loại
              if (!is_array($correctAnswer)) {
                $correctAnswer = [$correctAnswer];
            }
            $correctAnswer = json_encode($correctAnswer, JSON_UNESCAPED_UNICODE);

            $questionData = [
                 'placement_test_version_id' => $data['placement_test_version_id'],
                'exercise_part_id' => $data['exercise_part_id'],
                'question_text' => $sub['question_text'],
                'correct_answer' => $correctAnswer,
                'explanation' => $sub['explanation'] ?? '',
                'order' => $sub['order'] ?? ($index + 1),
                'passage_id' => $passage->id,
                'test_type' => $data['test_type'],
                'skill' => $data['skill'] ?? null,
                'type' => $type,
                'ielts_content_id' => $ieltsContentId,
            ];


            // Nếu có id → cập nhật
            $q = null;
            if (isset($sub['id'])) {
                $q = QuestionTest::find($sub['id']);
                if ($q) {
                    Log::info('--- UPDATE QUESTION ---', [
                        'id' => $sub['id'] ?? null,
                        'old_correct_answer' => $q->correct_answer ?? null,
                        'new_correct_answer' => $questionData['correct_answer'] ?? null,
                        'type' => $type,
                        'full_sub' => $sub,
                    ]);
                    $q->options()->delete();


                    $q->update($questionData);
                }
            }

            // Nếu không có id → tạo mới
            if (!$q) {
                $q = QuestionTest::create($questionData);
            }

            // Tạo lại options
            if (!empty($sub['options']) && is_array($sub['options'])) {
                foreach ($sub['options'] as $label => $text) {
                    if (!empty($text)) {
                        QuestionOptionTest::create([
                            'question_test_id' => $q->id,
                            'label' => $label,
                            'content' => $text,
                        ]);
                    }
                }
            }
        }

        return response()->json(['message' => '✅ Cập nhật nhóm câu hỏi thành công']);
    }
}