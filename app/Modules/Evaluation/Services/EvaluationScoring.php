<?php

namespace App\Modules\Evaluation\Services;

use App\Models\ActivityEvaluation;
use App\Models\EvaluationForm;
use Illuminate\Validation\ValidationException;

/**
 * Weighted score of an evaluation form, shared by every evaluated subject.
 * Each answer is rescaled to 1–10 and weighted; the result is the weighted
 * average (normalized_score, 1–10).
 */
class EvaluationScoring
{
    /**
     * @param array<int, array{score?: mixed, note?: ?string}> $answers keyed by question id
     * @return array{weighted_points: float, weight_total: float, normalized_score: float, answers: list<array>}
     */
    public function score(EvaluationForm $form, array $answers): array
    {
        $questions = $form->questions()->where('is_active', true)->get();
        $weightedPoints = 0.0;
        $weightTotal = 0.0;
        $rows = [];

        foreach ($questions as $question) {
            $answer = $answers[$question->id] ?? null;
            if ($question->is_required && ! isset($answer['score'])) {
                throw ValidationException::withMessages(["answers.{$question->id}.score" => __('evaluation.validation.required_answer')]);
            }
            if (! isset($answer['score'])) continue;

            $score = (float) $answer['score'];
            if ($score < (float) $question->minimum_score || $score > (float) $question->maximum_score) {
                throw ValidationException::withMessages(["answers.{$question->id}.score" => __('evaluation.validation.score_range')]);
            }
            $normalized = (($score - (float) $question->minimum_score) / max(0.01, (float) $question->maximum_score - (float) $question->minimum_score)) * 9 + 1;
            $weightedPoints += $normalized * (float) $question->weight;
            $weightTotal += (float) $question->weight;
            $rows[] = [
                'evaluation_question_id' => $question->id,
                'question_ar' => $question->question_ar ?: $question->question,
                'question_en' => $question->question_en ?: $question->question,
                'minimum_score' => $question->minimum_score,
                'maximum_score' => $question->maximum_score,
                'weight' => $question->weight,
                'score' => $score,
                'weighted_score' => $normalized * (float) $question->weight,
                'question_sort_order' => $question->sort_order,
                'note' => $answer['note'] ?? null,
            ];
        }

        if ($weightTotal <= 0) {
            throw ValidationException::withMessages(['form' => __('evaluation.validation.configuration')]);
        }

        return [
            'weighted_points' => $weightedPoints,
            'weight_total' => $weightTotal,
            'normalized_score' => round($weightedPoints / $weightTotal, 2),
            'answers' => $rows,
        ];
    }

    public function storeAnswers(ActivityEvaluation $evaluation, array $scored): void
    {
        foreach ($scored['answers'] as $row) {
            $evaluation->answers()->create($row);
        }
    }
}
