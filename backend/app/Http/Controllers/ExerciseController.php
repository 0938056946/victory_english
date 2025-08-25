<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\ExercisePart;

class ExerciseController extends Controller
{
    public function getExerciseQuestions($id)
    {
        $exercise = Exercise::with([
            'questions.options' => fn($q) => $q->orderBy('option_label'),
            'questions.passage',
            'questions.ieltsContent',
        ])->findOrFail($id);
    
        // Nhóm câu hỏi theo part
        $partIds = $exercise->questions->pluck('exercise_part_id')->unique()->filter();
        $parts = ExercisePart::whereIn('id', $partIds)->get()->keyBy('id');
        $ieltsContentIds = $exercise->questions->pluck('ielts_content_id')->unique()->filter();
        $ieltsContents = \App\Models\IeltsContent::whereIn('id', $ieltsContentIds)->get()->map(function ($c) {
            return [
                'id' => $c->id,
                'content' => $c->content,
                
            ];
        });
        $groupedQuestions = [];
    
        $shownIeltsContentIds = [];

        foreach ($exercise->questions as $question) {
            $partId = $question->exercise_part_id;
            $partName = $parts[$partId]->name ?? 'Part ' . $partId;
        
            if (!isset($groupedQuestions[$partName])) {
                $groupedQuestions[$partName] = [];
            }
        
            $formattedQuestion = [
                'id' => $question->id,
                'content' => $question->content,
                'type' => $question->type,
                'correct_answer' => $question->correct_answer,
                'explanation' => $question->explanation,
                'order' => $question->order,
                'image_url' => $question->image_url,
                'audio_url' => $question->audio_url,
                'exercise_part_id' => $question->exercise_part_id,
                'passage_id' => $question->passage_id,
                'ielts_content_id' => $question->ielts_content_id,
            ];
        
            // ✅ Chỉ hiển thị ielts_content ở câu đầu tiên
            if ($question->ielts_content_id && !in_array($question->ielts_content_id, $shownIeltsContentIds)) {
                $ieltsContent = $ieltsContents->firstWhere('id', $question->ielts_content_id);
                if ($ieltsContent) {
                    $formattedQuestion['ielts_content'] = $ieltsContent;
                    $shownIeltsContentIds[] = $question->ielts_content_id;
                }
            }
        
            if (in_array($question->type, ['multiple_choice', 'checkbox'])) {
                $formattedQuestion['options'] = $question->options;
            }
            
        
            $groupedQuestions[$partName][] = $formattedQuestion;
        }
        
        // Lấy danh sách passages
        $passageIds = $exercise->questions->pluck('passage.id')->unique()->filter();
        $passages = \App\Models\Passage::whereIn('id', $passageIds)->get()->map(function ($p) {
            return [
                'id' => $p->id,
                'content' => $p->content,
                'image_url' => $p->image_url,
            ];
        });
    
        // Lấy danh sách ielts_contents từ các câu hỏi
        $ieltsContentIds = $exercise->questions->pluck('ielts_content_id')->unique()->filter();
        $ieltsContents = \App\Models\IeltsContent::whereIn('id', $ieltsContentIds)->get()->map(function ($c) {
            return [
                'id' => $c->id,
                'content' => $c->content,
                'image_url' => $c->image_url ?? null,
            ];
        });
    
        $resourceUrl = $exercise->resource_url
            ? url("/storage/exercises" . $exercise->resource_url)
            : null;
    
        $videoUrl = $exercise->video_lesson
            ? url("/storage/exercises/video/" . $exercise->video_lesson)
            : null;
    
        return response()->json([
            'id' => $exercise->id,
            'title' => $exercise->title,
            'skill' => $exercise->skill,
            'level' => $exercise->level,
            'description' => $exercise->description,
            'type' => $exercise->type,
            'audio_url' => $exercise->audio_url,
            'resource_url' => $resourceUrl,
            'video_lesson' => $videoUrl,
            'questions_by_part' => $groupedQuestions,
            'passages' => $passages,
            'ielts_contents' => $ieltsContents,
            'lesson_id' => $exercise->lesson_id,
        ]);
    }
}    