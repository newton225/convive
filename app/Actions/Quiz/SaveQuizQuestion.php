<?php

namespace App\Actions\Quiz;

use App\Enums\QuizQuestionType;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cree ou modifie une question et ses propositions. Une question deja jouee ne change plus : le
 * journal de son tirage doit rester vrai (spec, « Garde-fous »).
 */
class SaveQuizQuestion
{
    private const Letters = ['A', 'B', 'C', 'D'];

    /**
     * @param  array{type: string, prompt: string, duration_seconds: int|string, options: array<int, array{text?: string|null, is_correct: bool|string|int}>}  $data
     */
    public function handle(QuizRound $round, array $data, ?QuizQuestion $question = null): QuizQuestion
    {
        if ($question?->isPlayed()) {
            throw ValidationException::withMessages(['question' => __('quiz.editor.errors.played')]);
        }

        if (in_array(QuizQuestion::promptKey($data['prompt']), $round->quiz->promptKeys($question?->id), true)) {
            throw ValidationException::withMessages(['prompt' => __('quiz.editor.errors.duplicate')]);
        }

        $type = QuizQuestionType::from($data['type']);

        return DB::transaction(function () use ($round, $data, $question, $type) {
            $question ??= new QuizQuestion([
                'quiz_round_id' => $round->id,
                'position' => (int) $round->questions()->max('position') + 1,
            ]);

            $question->fill([
                'type' => $type,
                'prompt' => trim($data['prompt']),
                'duration_seconds' => (int) $data['duration_seconds'],
            ])->save();

            $question->options()->delete();

            foreach (array_values($data['options']) as $index => $option) {
                $label = $type === QuizQuestionType::TrueFalse ? ($index === 0 ? 'Vrai' : 'Faux') : self::Letters[$index];

                QuizOption::create([
                    'quiz_question_id' => $question->id,
                    'label' => $label,
                    'text' => $type === QuizQuestionType::TrueFalse ? $label : trim((string) ($option['text'] ?? '')),
                    'is_correct' => filter_var($option['is_correct'], FILTER_VALIDATE_BOOLEAN),
                    'position' => $index + 1,
                ]);
            }

            return $question->load('options');
        });
    }
}
