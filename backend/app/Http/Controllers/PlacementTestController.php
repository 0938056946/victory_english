<?php

namespace App\Http\Controllers;

use App\Models\PlacementTest;
use App\Models\PlacementTestAnswer;
use App\Models\QuestionTest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\PlacementTestQuestion;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;


class PlacementTestController extends Controller
{

    private const TOEIC_QUESTION_LIMIT = 100; //sai thì xóa phần này
    private const IELTS_QUESTION_LIMIT = 40; //sai thì xóa phần này

    // 📌 1. Bắt đầu bài test
    public function start(Request $request)
    {
        $request->validate([
            'test_type' => 'required|in:toeic,ielts',
        ]);

        // ✅ Nếu user đã có bài test CHƯA HOÀN THÀNH → xoá sạch dữ liệu cũ
        $existingTest = PlacementTest::where('user_id', Auth::id())
            ->where('test_type', $request->test_type)
            ->latest() // lấy dự vào created
            ->first();

        if ($existingTest) {
            PlacementTestQuestion::where('placement_test_id', $existingTest->id)->delete();
            PlacementTestAnswer::where('placement_test_id', $existingTest->id)->delete();
            $existingTest->delete();
        }

        // ✅ Tạo bài test mới
        $test = PlacementTest::create([
            'user_id' => Auth::id(),
            'test_type' => $request->test_type,
            'level' => $request->level,
            'current_score' => $request->current_score,
            'started_at' => now(),
        ]);

        return response()->json([
            'message' => 'Bắt đầu bài test thành công',
            'test_id' => $test->id,
        ]);
    }



    // 📌 2. Lấy câu hỏi theo đề
    public function show($id)
    {
        $test = PlacementTest::where('id', $id)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $versionListening = null;
        $versionReading = null;

        // 🧠 Kiểm tra nếu đã có câu hỏi
        $existingQuestions = PlacementTestQuestion::where('placement_test_id', $test->id)->pluck('question_test_id');
        $hasQuestions = $existingQuestions->isNotEmpty();

        if ($hasQuestions) {
            $questionModels = QuestionTest::whereIn('id', $existingQuestions)->get();

            $existingListeningVersion = $questionModels->where('skill', 'listening')->first()?->placement_test_version_id;
            $existingReadingVersion = $questionModels->where('skill', 'reading')->first()?->placement_test_version_id;

            // 🎲 Random 2 version mới
            $versionListening = \App\Models\PlacementTestVersion::where('test_type', $test->test_type)->inRandomOrder()->first();

            do {
                $versionReading = \App\Models\PlacementTestVersion::where('test_type', $test->test_type)->inRandomOrder()->first();
            } while ($versionReading->id === $versionListening->id);

            // 🚨 Nếu version khác → xoá câu hỏi và đáp án cũ
            if (
                $existingListeningVersion !== $versionListening->id ||
                $existingReadingVersion !== $versionReading->id
            ) {
                PlacementTestQuestion::where('placement_test_id', $test->id)->delete();

                $listeningIds = QuestionTest::where('skill', 'listening')
                    ->where('placement_test_version_id', $existingListeningVersion)
                    ->pluck('id');

                $readingIds = QuestionTest::where('skill', 'reading')
                    ->where('placement_test_version_id', $existingReadingVersion)
                    ->pluck('id');

                $allDeleteIds = $listeningIds->merge($readingIds);

                PlacementTestAnswer::where('placement_test_id', $test->id)
                    ->whereIn('question_test_id', $allDeleteIds)
                    ->delete();

                Log::info('🔥 Xoá dữ liệu vì version mới khác', [
                    'test_id' => $test->id,
                    'deleted_question_ids' => $allDeleteIds,
                ]);

                $hasQuestions = false; // để random lại
            } else {
                // ✅ Nếu version giống → dùng lại
                $questions = QuestionTest::with(['options', 'passage', 'ieltsContent', 'exercisePart'])
                    ->whereIn('id', $existingQuestions)
                    ->get();

                $listeningQuestions = $questions->where('skill', 'listening')->values();
                $readingQuestions = $questions->where('skill', 'reading')->values();

                $versionListening = \App\Models\PlacementTestVersion::find($existingListeningVersion);
                goto return_response;
            }
        }

        // Nếu chưa có hoặc cần random lại
        if (!$hasQuestions) {
            if ($test->test_type === 'toeic') {
                $versionListening = \App\Models\PlacementTestVersion::where('test_type', 'toeic')->inRandomOrder()->first();
                do {
                    $versionReading = \App\Models\PlacementTestVersion::where('test_type', 'toeic')->inRandomOrder()->first();
                } while ($versionReading->id === $versionListening->id);

                $listeningQuestions = QuestionTest::with(['options', 'passage', 'ieltsContent', 'exercisePart'])
                    ->where('placement_test_version_id', $versionListening->id)
                    ->where('skill', 'listening')
                    ->where('test_type', 'toeic')
                    ->orderBy('order')
                    ->limit(self::TOEIC_QUESTION_LIMIT)
                    ->get();

                $readingQuestions = QuestionTest::with(['options', 'passage', 'ieltsContent', 'exercisePart'])
                    ->where('placement_test_version_id', $versionReading->id)
                    ->where('skill', 'reading')
                    ->where('test_type', 'toeic')
                    ->orderBy('order')
                    ->limit(self::TOEIC_QUESTION_LIMIT)
                    ->get();
            } else {
                $versionListening = \App\Models\PlacementTestVersion::where('test_type', 'ielts')->inRandomOrder()->first();
                do {
                    $versionReading = \App\Models\PlacementTestVersion::where('test_type', 'ielts')->inRandomOrder()->first();
                } while ($versionReading->id === $versionListening->id);

                $listeningQuestions = QuestionTest::with(['options', 'passage', 'ieltsContent', 'exercisePart'])
                    ->where('placement_test_version_id', $versionListening->id)
                    ->where('skill', 'listening')
                    ->where('test_type', 'ielts')
                    ->orderBy('order')
                    ->limit(40)
                    ->get();

                $readingQuestions = QuestionTest::with(['options', 'passage', 'ieltsContent', 'exercisePart'])
                    ->where('placement_test_version_id', $versionReading->id)
                    ->where('skill', 'reading')
                    ->where('test_type', 'ielts')
                    ->orderBy('order')
                    ->limit(40)
                    ->get();
            }

            $allIds = $listeningQuestions->pluck('id')->merge($readingQuestions->pluck('id'))->unique();
            $insertData = $allIds->map(fn($qid) => [
                'placement_test_id' => $test->id,
                'question_test_id' => $qid,
            ])->toArray();

            PlacementTestQuestion::insert($insertData);
        }

        return_response:

        $passages = $readingQuestions->pluck('passage')->merge($listeningQuestions->pluck('passage'))->filter()->unique('id')->values();
        $passages->transform(function ($passage) {
            if ($passage->image_url && !str_starts_with($passage->image_url, 'http')) {
                $passage->image_url = url('storage/exercises/img/' . $passage->image_url);
            }
            return $passage;
        });

        $ieltsContents = $readingQuestions->pluck('ieltsContent')->merge($listeningQuestions->pluck('ieltsContent'))->filter()->unique('id')->values();

        $listeningQuestions->transform(function ($q) {
            if ($q->image_url && !str_starts_with($q->image_url, 'http')) {
                $q->image_url = url('storage/exercises/img/' . $q->image_url);
            }
            return $q;
        });

        $readingQuestions->transform(function ($q) {
            if ($q->image_url && !str_starts_with($q->image_url, 'http')) {
                $q->image_url = url('storage/exercises/img/' . $q->image_url);
            }
            return $q;
        });

        return response()->json([
            'title' => 'Placement Test',
            'audio_url' => $versionListening?->audio_url,
            'listening_questions' => $listeningQuestions->values(),
            'reading_questions' => $readingQuestions->values(),
            'passages' => $passages,
            'ielts_contents' => $ieltsContents,
        ]);
    }


    // 📌 3. Gửi từng câu trả lời
    public function submitAnswer(Request $request, $id)
    {
        $request->validate([
            'question_test_id' => 'required|exists:question_tests,id',
            'user_answer' => 'required|string|max:255',
            'current_answered_ids' => 'nullable|array',
        ]);

        // ✅ Tìm bài test đang làm
        $test = PlacementTest::where('id', $id)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $question = QuestionTest::with('exercisePart')->findOrFail($request->question_test_id);
        $userAnswer = $this->normalizeTextAnswer($request->user_answer);
        $correctAnswerRaw = $question->correct_answer;

        // ✅ Tính đúng/sai với logic JSON/string đều xử lý được
        $isCorrect = false;

        try {
            $parsed = json_decode($correctAnswerRaw, true);

            if (is_array($parsed)) {
                // Nếu là JSON array
                $normalizedCorrects = array_map([$this, 'normalizeTextAnswer'], $parsed);
                $isCorrect = in_array($userAnswer, $normalizedCorrects);
            } else {
                // Nếu là string JSON không hợp lệ → fallback
                $isCorrect = $userAnswer === $this->normalizeTextAnswer($correctAnswerRaw);
            }
        } catch (\Throwable $e) {
            // Nếu lỗi JSON → fallback so sánh chuỗi
            $isCorrect = $userAnswer === $this->normalizeTextAnswer($correctAnswerRaw);
        }

        // ✅ Xử lý: xoá các câu đã làm trước đây mà hôm nay không còn làm nữa
        if ($request->filled('current_answered_ids')) {
            $currentAnsweredIds = $request->input('current_answered_ids');

            PlacementTestAnswer::where('placement_test_id', $test->id)
                ->whereNotIn('question_test_id', $currentAnsweredIds)
                ->delete();
        }

        // ✅ Ghi nhận câu trả lời mới hoặc cập nhật
        $existing = PlacementTestAnswer::where('placement_test_id', $test->id)
            ->where('question_test_id', $question->id)
            ->first();

        if ($existing) {
            $existing->update([
                'user_answer' => $request->user_answer,
                'is_correct' => $isCorrect,
                'answered_at' => now(),
            ]);
        } else {
            PlacementTestAnswer::create([
                'placement_test_id' => $test->id,
                'question_test_id' => $question->id,
                'user_answer' => $request->user_answer,
                'is_correct' => $isCorrect,
                'answered_at' => now(),
            ]);
        }

        return response()->json([
            'message' => 'Ghi nhận câu trả lời',
            'correct' => $isCorrect,
        ]);
    }


    // 📌 4. Nộp bài
    public function submitTest($id)
    {
        $test = PlacementTest::where('id', $id)->where('user_id', Auth::id())->firstOrFail();

        // ⚠️ Tránh nộp lại
        if ($test->status === 'completed') {
            return response()->json([
                'message' => 'Bài test đã được nộp trước đó.',
                'score' => $test->score,
                'listening_score' => $test->listening_score,
                'reading_score' => $test->reading_score,
                'has_listening' => $test->listening_score > 0,
                'has_reading' => $test->reading_score > 0,
            ], 200);
        }

        // Lấy toàn bộ câu trả lời có kèm thông tin Part
        $answers = $test->answers()->with(['question', 'question.exercisePart'])->get();


        // Kiểm tra xem user có làm phần nào không
        $hasListeningAnswers = $answers->contains(fn($a) => $a->question->skill === 'listening');
        $hasReadingAnswers = $answers->contains(fn($a) => $a->question->skill === 'reading');

        // Đếm số câu đúng
        $listeningCorrect = $hasListeningAnswers
            ? $answers->filter(fn($a) => $a->question->skill === 'listening' && $a->is_correct)->count()
            : 0;

        $readingCorrect = $hasReadingAnswers
            ? $answers->filter(fn($a) => $a->question->skill === 'reading' && $a->is_correct)->count()
            : 0;

        // Tổng câu hỏi chuẩn theo loại bài test
        $total = $test->test_type === 'ielts' ? 80 : 200;
        $correctCount = $answers->where('is_correct', true)->count();

        // ✅ Tính điểm
        if ($test->test_type === 'toeic') {

            $listeningScore = $hasListeningAnswers
                ? $this->toeicListeningScore($listeningCorrect)
                : 0;

            $readingScore = $hasReadingAnswers
                ? $this->toeicReadingScore($readingCorrect)
                : 0;

            $score = $listeningScore + $readingScore;
        } else {

            $listeningScore = $hasListeningAnswers
                ? $this->ieltsBandScore($listeningCorrect, 40)
                : 0;

            $readingScore = $hasReadingAnswers
                ? $this->ieltsBandScore($readingCorrect, 40)
                : 0;


            $score = round((($listeningScore + $readingScore) / 2) * 2) / 2;
        }

        // ✅ Cập nhật kết quả bài test
        $test->update([
            'score' => $score,
            'listening_score' => $listeningScore,
            'reading_score' => $readingScore,
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        // 🪵 Log cho IELTS
        if ($test->test_type === 'ielts') {
            Log::info('🧪 DEBUG IELTS Listening', [
                'listeningCorrect' => $listeningCorrect,
                'listeningScore' => $listeningScore,
            ]);
            Log::info('IELTS Scores', [
                'test_id' => $test->id,
                'user_id' => $test->user_id,
                'listening_correct' => $listeningCorrect,
                'reading_correct' => $readingCorrect,
                'listening_band' => $listeningScore,
                'reading_band' => $readingScore,
                'overall_band' => $score
            ]);
        }


        // ✅ Trả kết quả JSON
        return response()->json([
            'message' => 'Bài test đã được nộp',
            'score' => $score,
            'listening_score' => $listeningScore,
            'reading_score' => $readingScore,
            'correct_count' => $correctCount,
            'total_questions' => $total,
            'has_listening' => $hasListeningAnswers,
            'has_reading' => $hasReadingAnswers,
        ]);
    }

    // 📌 5. Xem kết quả
    public function result($id)
    {
        $userId = Auth::id();

        $test = PlacementTest::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();

        // ✅ Lấy danh sách câu hỏi và câu trả lời
        $questionIds = PlacementTestQuestion::where('placement_test_id', $test->id)
            ->pluck('question_test_id');

        $questions = QuestionTest::with(['options', 'passage', 'ieltsContent', 'exercisePart'])
            ->whereIn('id', $questionIds)
            ->get()
            ->sortBy('id')
            ->values();

        $answers = PlacementTestAnswer::where('placement_test_id', $test->id)
            ->get()
            ->keyBy('question_test_id');

        // ✅ Ghép câu hỏi + câu trả lời + chấm điểm
        $merged = $questions->map(function ($question) use ($answers) {
            $answer = $answers->get($question->id);
            $userAnswer = strtolower(trim(preg_replace('/\s+/', '', $answer->user_answer ?? '')));

            $correctAnswer = '';
            try {
                $parsed = json_decode($question->correct_answer, true);
                $correctAnswer = is_array($parsed)
                    ? strtolower(trim(preg_replace('/\s+/', '', $parsed[0])))
                    : strtolower(trim(preg_replace('/\s+/', '', $question->correct_answer)));
            } catch (\Throwable $e) {
                $correctAnswer = strtolower(trim(preg_replace('/\s+/', '', $question->correct_answer)));
            }

            $isCorrect = $userAnswer === $correctAnswer;

            // ✅ Fix đường dẫn ảnh passage nếu có
            if ($question->passage && $question->passage->image_url && !str_starts_with($question->passage->image_url, 'http')) {
                $question->passage->image_url = url('storage/exercises/img/' . $question->passage->image_url);
            }

            return [
                'question' => $question,
                'user_answer' => $answer->user_answer ?? '',
                'is_correct' => $isCorrect,
            ];
        });

        // ✅ Tính điểm
        $correctCount = $merged->where('is_correct', true)->count();
        $totalQuestions = $merged->count();

        $listeningCorrect = $merged->where('is_correct', true)->filter(fn($x) => $x['question']->skill === 'listening')->count();
        $readingCorrect = $merged->where('is_correct', true)->filter(fn($x) => $x['question']->skill === 'reading')->count();

        $listeningScore = 0;
        $readingScore = 0;
        $finalScore = 0;

        if ($test->test_type === 'toeic') {
            $listeningScore = $this->toeicListeningScore($listeningCorrect);
            $readingScore = $this->toeicReadingScore($readingCorrect);
            $finalScore = $listeningScore + $readingScore;
        } else {
            $rawListening = $this->ieltsBandScore($listeningCorrect, 40);
            $rawReading = $this->ieltsBandScore($readingCorrect, 40);

            $listeningScore = (float) number_format($rawListening, 1, '.', '');

            $readingScore = (float) number_format($rawReading, 1, '.', '');

            $finalScore = round((($listeningScore + $readingScore) / 2) * 2) / 2;

            Log::info('🧪 IELTS DEBUG', [
                'listeningCorrect' => $listeningCorrect,
                'readingCorrect' => $readingCorrect,
                'rawListening' => $rawListening,
                'rawReading' => $rawReading,
                'listeningScore' => $listeningScore,
                'readingScore' => $readingScore,
                'finalScore' => $finalScore,
            ]);
        }

        // ✅ Cập nhật kết quả
        $test->update([
            'score' => $finalScore,
            'listening_score' => $listeningScore,
            'reading_score' => $readingScore,
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        $test->refresh();

        return response()->json([
            'test_id' => $test->id,
            'test_type' => $test->test_type,
            'listening_score' => (float) number_format($test->listening_score, 1, '.', ''),
            'reading_score'   => (float) number_format($test->reading_score, 1, '.', ''),
            'score'           => (float) number_format($test->score, 1, '.', ''),

            'total_questions' => $totalQuestions,
            'correct_count' => $correctCount,
            'answers' => $merged,
        ]);
    }


    private function toeicListeningScore($correct)
    {
        $map = [
            1 => 5,
            18 => 10,
            19 => 15,
            20 => 20,
            21 => 25,
            22 => 30,
            23 => 35,
            24 => 40,
            25 => 45,
            26 => 50,
            27 => 55,
            28 => 60,
            29 => 70,
            30 => 80,
            31 => 85,
            32 => 90,
            33 => 95,
            34 => 100,
            35 => 105,
            36 => 115,
            37 => 125,
            38 => 135,
            39 => 140,
            40 => 150,
            41 => 160,
            42 => 170,
            43 => 175,
            44 => 180,
            45 => 190,
            46 => 200,
            47 => 205,
            48 => 215,
            49 => 220,
            50 => 225,
            51 => 230,
            52 => 235,
            53 => 245,
            54 => 255,
            55 => 260,
            56 => 265,
            57 => 275,
            58 => 285,
            59 => 290,
            60 => 295,
            61 => 300,
            62 => 310,
            63 => 320,
            64 => 325,
            65 => 330,
            66 => 335,
            67 => 340,
            68 => 345,
            69 => 350,
            70 => 355,
            71 => 360,
            72 => 365,
            73 => 370,
            74 => 375,
            75 => 385,
            76 => 395,
            77 => 400,
            78 => 405,
            79 => 415,
            80 => 420,
            81 => 425,
            82 => 430,
            83 => 435,
            84 => 440,
            85 => 445,
            86 => 455,
            87 => 460,
            88 => 465,
            89 => 475,
            90 => 480,
            91 => 485,
            92 => 490,
            93 => 495,
            94 => 495,
            95 => 495,
            96 => 495,
            97 => 495,
            98 => 495,
            99 => 495,
            100 => 495
        ];

        return $correct > 0 ? ($map[$correct] ?? 5) : 0;

    }

    private function toeicReadingScore($correct)
    {
        $map = [
            1 => 5,
            18 => 5,
            19 => 5,
            20 => 5,
            21 => 5,
            22 => 10,
            23 => 15,
            24 => 20,
            25 => 25,
            26 => 30,
            27 => 35,
            28 => 40,
            29 => 45,
            30 => 55,
            31 => 60,
            32 => 65,
            33 => 70,
            34 => 75,
            35 => 80,
            36 => 85,
            37 => 90,
            38 => 95,
            39 => 105,
            40 => 115,
            41 => 120,
            42 => 125,
            43 => 130,
            44 => 135,
            45 => 140,
            46 => 145,
            47 => 155,
            48 => 160,
            49 => 170,
            50 => 175,
            51 => 185,
            52 => 195,
            53 => 205,
            54 => 210,
            55 => 215,
            56 => 220,
            57 => 230,
            58 => 240,
            59 => 245,
            60 => 250,
            61 => 255,
            62 => 260,
            63 => 270,
            64 => 275,
            65 => 280,
            66 => 285,
            67 => 290,
            68 => 295,
            69 => 295,
            70 => 300,
            71 => 310,
            72 => 315,
            73 => 320,
            74 => 325,
            75 => 330,
            76 => 335,
            77 => 340,
            78 => 345,
            79 => 355,
            80 => 360,
            81 => 370,
            82 => 375,
            83 => 385,
            84 => 390,
            85 => 395,
            86 => 405,
            87 => 415,
            88 => 420,
            89 => 425,
            90 => 435,
            91 => 440,
            92 => 450,
            93 => 455,
            94 => 460,
            95 => 470,
            96 => 475,
            97 => 485,
            98 => 485,
            99 => 490,
            100 => 495
        ];

        return $correct > 0 ? ($map[$correct] ?? 5) : 0;

    }


    private function ieltsBandScore($correct, $total)
    {
        if ($total !== 40) {
            return 0; // IELTS chuẩn có 40 câu
        }

        $bandMapping = [
            [39, 40, 9.0],
            [37, 38, 8.5],
            [35, 36, 8.0],
            [33, 34, 7.5],
            [30, 32, 7.0],
            [27, 29, 6.5],
            [23, 26, 6.0],
            [20, 22, 5.5],
            [16, 19, 5.0],
            [13, 15, 4.5],
            [10, 12, 4.0],
            [7, 9, 3.5],
            [5, 6, 3.0],
            [3, 4, 2.5],
            [1, 2, 2.0],
        ];

        foreach ($bandMapping as [$min, $max, $band]) {
            if ($correct >= $min && $correct <= $max) {
                return $band;
            }
        }

        return 0;
    }


    private function normalizeTextAnswer($text)
    {
        return strtoupper(trim(str_replace(['(', ')', '.', ',', ';', ':'], '', $text)));
    }
}
