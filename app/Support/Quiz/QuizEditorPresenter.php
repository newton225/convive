<?php

namespace App\Support\Quiz;

use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\QuizRound;

/**
 * Les props de l'editeur : tout le jeu, bonnes reponses comprises. Reserve au back-office, jamais
 * aux pages des invites.
 */
final class QuizEditorPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Quiz $quiz): array
    {
        $quiz->load('rounds.questions.options');

        return [
            'id' => $quiz->id,
            'requiresArrival' => $quiz->requires_arrival,
            'shuffleQuestions' => $quiz->shuffle_questions,
            'started' => $quiz->questions()->whereNotNull('played_at')->exists(),
            'phase' => $quiz->phase->value,
            'rounds' => $quiz->rounds->map(fn (QuizRound $round) => [
                'id' => $round->id,
                'name' => $round->name,
                'position' => $round->position,
                'questions' => $round->questions->map(fn (QuizQuestion $question) => [
                    'id' => $question->id,
                    'position' => $question->position,
                    'type' => $question->type->value,
                    'prompt' => $question->prompt,
                    'durationSeconds' => $question->duration_seconds,
                    'isPlayed' => $question->isPlayed(),
                    'options' => $question->options->map(fn (QuizOption $option) => [
                        'id' => $option->id,
                        'label' => $option->label,
                        'text' => $option->text,
                        'isCorrect' => $option->is_correct,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
