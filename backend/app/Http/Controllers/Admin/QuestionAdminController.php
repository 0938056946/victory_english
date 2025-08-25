<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Passage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Models\IeltsContent;

class QuestionAdminController extends Controller
{
    //lấy danh sách câu hỏi
    public function index(Request $request)
    {
        //truy vấn câu hỏi theo bài học
        //request là đối tượng do laravel cập chưa toàn bộ dữ liệu người dùng gửi lên, query là chuỗi url nếu không có sẽ là null
        $exerciseId = $request->query('exercise_id');
//truy vấn dữ liệu từ bảng question
        $questions = Question::with(['options', 'passage', 'exercisePart', 'ieltsContent'])
        //lọc theo exercise_id nếu có giá trị , where là điều kiện lọc, when là nếu không có điều kiện lọc thì bỏ qua
            ->when($exerciseId, fn($q) => $q->where('exercise_id', $exerciseId))
            //sắp xếp câu hỏi theo thứ tự cột order
            ->orderBy('order')
            //thực hiện truy vấn và lấy toàn bộ kết quả
            ->get();
//trả dữ liệu về theo dạng json
        return response()->json($questions);
    }

    public function store(Request $request)
    {
        // Đây là phần khai báo và kiểm tra dữ liệu đầu vào khi tạo một câu hỏi mới.
        //$data là một biến được khai báo để lưu dữ liệu đã được kiểm tra hợp lệ từ request.
        $data = $request->validate([
            'exercise_id' => 'required|exists:exercises,id',
            'exercise_part_id' => 'required|exists:exercise_parts,id',
            'is_passage' => 'nullable|boolean',
            'question_type' => 'nullable|in:multiple_choice,text,checkbox',
            'test_type' => 'nullable|in:toeic,ielts',
            'skill' => 'nullable|in:listening,reading',
            'content' => 'nullable|string',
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
        //Lấy kỹ năng người dùng chọn
        //Gán vào $data['skill']
        $type = $request->input('question_type') ?? 'multiple_choice';
        $data['type'] = $type;

        // if (!$request->boolean('is_passage') && empty($data['content']) && !$request->hasFile('image_file')) {
        //     return response()->json(['message' => 'Phải có nội dung hoặc ảnh cho câu hỏi.'], 422);
        // }
//Nếu là câu tự luận IELTS → tạo bản ghi trong bảng ielts_contents, sau đó gắn ielts_content_id vào câu hỏi.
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

//Nếu có file ảnh → lưu vào thư mục storage/app/public/exercises/img và lưu tên file vào DB.
//$request là toàn bộ dữ liệu gửi lên từ frontend (form).hasfile dùng để kiểm tra có file hay không
        if ($request->hasFile('image_file')) {
            //lấy file ảnh vừa gửi lên lưu vào thư mục storage/app/public/exercises/img
            $filename = $request->file('image_file')->store('exercises/img', 'public');
            //lấy tên file sau đó gắn vào $data['image_url'] để lưu database
            $data['image_url'] = basename($filename);
        }

        // ========== PASSAGE ==========
        //kiểm tra ràng buộc
        if ($request->boolean('is_passage')) {
            if (!$request->filled('passage_content') && !$request->hasFile('passage_image')) {
                return response()->json(['message' => 'Phải có nội dung đoạn văn hoặc ảnh.'], 422);
            }

            $subQuestions = json_decode($request->input('sub_questions'), true);
            if (!is_array($subQuestions) || count($subQuestions) === 0) {
                return response()->json(['message' => 'Phải có ít nhất 1 câu hỏi con.'], 422);
            }
//tạo văn bản
            $passageData = [
                'content' => $request->input('passage_content'),
                'exercise_id' => $data['exercise_id'],
                'exercise_part_id' => $data['exercise_part_id'],
            ];

            if ($request->hasFile('passage_image')) {
                $filename = $request->file('passage_image')->store('exercises/img', 'public');
                $passageData['image_url'] = basename($filename);
            }

            $passage = Passage::create($passageData);
            $data['passage_id'] = $passage->id;

            foreach ($subQuestions as $index => $sub) {
                $subType = isset($sub['type']) && in_array($sub['type'], ['text', 'checkbox', 'multiple_choice'])
                    ? $sub['type']
                    : 'multiple_choice';



                // Kiểm tra đáp án đúng theo loại
                if ($subType === 'text' && empty($sub['correct_answer'])) continue;

                if ($subType === 'multiple_choice' && empty($sub['correct_answer'])) continue;

                if ($subType === 'checkbox') {
                    if (empty($sub['correct_answer']) || !is_array($sub['correct_answer']) || count($sub['correct_answer']) < 2) {
                        continue;
                    }
                }

                // Chuyển đáp án đúng về dạng JSON array
                $correct = json_encode((array) $sub['correct_answer']);

                $subQ = [
                    'exercise_id' => $data['exercise_id'],
                    'exercise_part_id' => $data['exercise_part_id'],
                    'content' => $sub['content'],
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

                $subQuestion = Question::create($subQ);

                // Tạo options nếu không phải câu tự luận
                if ($subType !== 'text' && !empty($sub['options']) && is_array($sub['options'])) {
                    foreach ($sub['options'] as $label => $text) {
                        if (!empty($text)) {
                            QuestionOption::create([
                                'question_id' => $subQuestion->id,
                                'option_label' => $label,
                                'option_text' => $text,
                            ]);
                        }
                    }
                }
            }

            $firstQuestion = Question::where('passage_id', $passage->id)->with(['options', 'exercisePart', 'ieltsContent'])->first();
            return response()->json($firstQuestion, 201);
        }
        // ========== TEXT ==========

        if ($type === 'text') {
            $data['correct_answer'] = json_encode(json_decode($data['correct_answer'], true));
            $question = Question::create($data);
            return response()->json($question->load(['exercisePart', 'ieltsContent']), 201);
        }

        // ========== MULTIPLE_CHOICE / CHECKBOX ==========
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

        // ✅ Lấy danh sách option_label đã nhập (bất kể option_text có rỗng hay không)
        $availableLabels = collect($options)->pluck('option_label')->toArray();

        // ✅ Kiểm tra: ít nhất 1 đáp án đúng hợp lệ
        $validCorrectAnswers = array_intersect($correctAnswerArr, $availableLabels);
        if (count($validCorrectAnswers) === 0) {
            return response()->json(['message' => 'Phải chọn ít nhất 1 đáp án đúng.'], 422);
        }

        // ✅ Lưu lại dạng mảng JSON
        $data['correct_answer'] = json_encode($correctAnswerArr);
        $question = Question::create($data);

        // ✅ Lưu tất cả options
        foreach ($options as $opt) {
            QuestionOption::create([
                'question_id' => $question->id,
                'option_label' => $opt['option_label'],
                'option_text' => $opt['option_text'] ?? '',
            ]);
        }

        return response()->json($question->load(['options', 'exercisePart', 'ieltsContent']), 201);
    }


    public function update(Request $request, $id)
    {
        $question = Question::findOrFail($id);

        $data = $request->validate([
            'exercise_part_id' => 'required|exists:exercise_parts,id',
            'content' => 'nullable|string',
            'correct_answer' => 'nullable|string',
            'explanation' => 'nullable|string',
            'order' => 'nullable|integer',
            'image_file' => 'nullable|file|mimes:jpg,jpeg,png',
            'remove_image' => 'nullable|boolean',
            'ielts_content' => 'nullable|string',
            'ielts_content_id' => 'nullable|exists:ielts_contents,id',
            'options' => 'nullable|string',
            'question_type' => 'required|in:multiple_choice,checkbox,text',
            'test_type' => 'required|in:toeic,ielts',
        ]);

        // Cập nhật type và test_type
        if ($request->filled('question_type')) {
            $question->type = $data['question_type'];
        }
        $question->test_type = $data['test_type'];
        $question->skill = $request->input('skill'); // ← thêm dòng này

        // Xoá ảnh cũ nếu cần
        if ($request->boolean('remove_image') && $question->image_url) {
            Storage::delete('public/exercises/img/' . $question->image_url);
            $question->image_url = null;
        }

        // Upload ảnh mới nếu có
        if ($request->hasFile('image_file')) {
            if ($question->image_url) {
                Storage::delete('public/exercises/img/' . $question->image_url);
            }
            $filename = $request->file('image_file')->store('exercises/img', 'public');
            $data['image_url'] = basename($filename);
        }

        // Cập nhật IELTS content nếu là câu tự luận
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

        // Xử lý correct_answer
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

        // Nếu là checkbox → ít nhất 2 đáp án đúng
        if ($question->type === 'checkbox' && count($correctArr) < 2) {
            return response()->json(['message' => 'Checkbox phải có ít nhất 2 đáp án đúng.'], 422);
        }

        $data['correct_answer'] = json_encode($correctArr);

        // Nếu là multiple_choice hoặc checkbox → kiểm tra đáp án hợp lệ
        if (in_array($question->type, ['multiple_choice', 'checkbox'])) {
            $options = json_decode($request->input('options'), true) ?? [];

            // Danh sách các option_label đã nhập
            $availableLabels = collect($options)->pluck('option_label')->toArray();

            // Phải có ít nhất 1 đáp án đúng khớp option_label
            $validCorrectAnswers = array_intersect($correctArr, $availableLabels);
            if (count($validCorrectAnswers) === 0) {
                return response()->json(['message' => 'Phải chọn ít nhất 1 đáp án đúng.'], 422);
            }

            // Cập nhật lại options (cho dù option_text rỗng vẫn lưu)
            foreach ($options as $opt) {
                if (isset($opt['option_label'])) {
                    QuestionOption::updateOrCreate(
                        [
                            'question_id' => $question->id,
                            'option_label' => $opt['option_label'],
                        ],
                        [
                            'option_text' => $opt['option_text'] ?? '',
                        ]
                    );
                }
            }

            // Xoá các option không còn tồn tại
            $currentLabels = collect($options)->pluck('option_label')->toArray();
            QuestionOption::where('question_id', $question->id)
                ->whereNotIn('option_label', $currentLabels)
                ->delete();
        } else {
            // Câu tự luận → xoá hết options cũ
            QuestionOption::where('question_id', $question->id)->delete();
        }

        // Cập nhật các dữ liệu còn lại
        $question->update($data);

        return response()->json(
            $question->fresh(['options', 'exercisePart', 'ieltsContent']),
            200
        );
    }

//Lấy toàn bộ câu hỏi trong 1 nhóm passage.
    public function getPassageGroup($passageId)
    {
        $passage = Passage::findOrFail($passageId);

        $questions = Question::with(['options', 'ieltsContent']) // <- THÊM ieltsContent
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
                    'content' => $q->content,
                    'correct_answer' => $q->correct_answer,
                    'explanation' => $q->explanation,
                    'type' => $q->type,
                    'options' => [
                        'A' => optional($q->options->firstWhere('option_label', 'A'))->option_text ?? '',
                        'B' => optional($q->options->firstWhere('option_label', 'B'))->option_text ?? '',
                        'C' => optional($q->options->firstWhere('option_label', 'C'))->option_text ?? '',
                        'D' => optional($q->options->firstWhere('option_label', 'D'))->option_text ?? '',
                    ],
                ];
            }),
        ]);
    }

    public function updatePassageGroup(Request $request, $id)
    {
        Log::info('REQ sub_questions:', ['data' => $request->input('sub_questions')]);

        $passage = Passage::findOrFail($id);

        $data = $request->validate([
            'exercise_id'=>'required|exists:exercises,id',
            'exercise_part_id' => 'required|exists:exercise_parts,id',
            'passage_content' => 'nullable|string',
            'passage_image' => 'nullable|file|mimes:jpg,jpeg,png',
            'test_type' => 'required|in:toeic,ielts',
            'skill' => 'nullable|in:listening,reading',
            'question_type' => 'nullable|in:multiple_choice,text',
            'ielts_content_id' => 'nullable|integer|exists:ielts_contents,id',
            'sub_questions' => 'required|json',
            'remove_passage_image' => 'nullable|boolean',
           

        ]);

        $data['ielts_content'] = $request->input('ielts_content');
        $data['ielts_content_id'] = $request->input('ielts_content_id');

        // Cập nhật nội dung passage
        $passage->exercise_part_id = $data['exercise_part_id'];
        $passage->content = $request->has('passage_content') ? $data['passage_content'] : null;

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

        // // Xoá câu hỏi cũ
        // 1. Tạo danh sách ID câu hỏi từ client gửi lên
        $subQuestions = json_decode($data['sub_questions'], true);
        $subIds = collect($subQuestions)->pluck('id')->filter()->toArray();

        // 2. Xoá những câu hỏi cũ không nằm trong danh sách ID đó
        $oldQuestions = Question::where('passage_id', $passage->id)->get();
        foreach ($oldQuestions as $q) {
            if (!in_array($q->id, $subIds)) {
                $q->options()->delete();
                $q->delete();
            }
        }


        // IELTS content xử lý
        $ieltsContentId = null;
        if (
            $data['test_type'] === 'ielts' &&
            ($data['question_type'] ?? '') === 'text' &&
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

        // Bắt đầu thêm lại các câu hỏi
        $subQuestions = json_decode($data['sub_questions'], true);
        if (!is_array($subQuestions)) {
            return response()->json(['message' => 'sub_questions không hợp lệ'], 422);
        }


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
                'exercise_id' => $data['exercise_id'],
                'exercise_part_id' => $data['exercise_part_id'],
                'content' => $sub['content'],
                'correct_answer' => $correctAnswer,
                'explanation' => $sub['explanation'] ?? '',
                'order' => $sub['order'] ?? ($index + 1),
                'passage_id' => $passage->id,
                'test_type' => $data['test_type'],
                'skill' => $data['skill'] ?? null,
                'type' => $type,
                'ielts_content_id' => $ieltsContentId,
            ];


            $q = null;
            if (isset($sub['id'])) {
                $q = Question::find($sub['id']);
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

            if (!$q) {
                $q = Question::create($questionData);
            }

            // ✅ Tạo options nếu có (trắc nghiệm hoặc checkbox)
            if (!empty($sub['options']) && is_array($sub['options'])) {
                foreach ($sub['options'] as $label => $text) {
                    if (!empty($text)) {
                        QuestionOption::create([
                            'question_id' => $q->id,
                            'option_label' => $label,
                            'option_text' => $text,
                        ]);
                    }
                }
            }
        }

        return response()->json(['message' => '✅ Cập nhật nhóm câu hỏi thành công']);
    }




    public function destroy($id)
    {
        $question = Question::findOrFail($id);

        if ($question->image_url) {
            Storage::delete('public/' . $question->image_url);
        }

        $question->options()->delete();
        $question->delete();

        return response()->json(['message' => '✅ Đã xoá câu hỏi và đáp án']);
    }
}
