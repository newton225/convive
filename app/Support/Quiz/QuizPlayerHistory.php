<?php

namespace App\Support\Quiz;

use App\Enums\QuizQuestionType;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizOption;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;

/**
 * « Mes resultats » d'un joueur, une fois le jeu termine (decision du 2026-12-08). Seules les questions
 * dont le gagnant a ete designe y figurent : leur reponse a forcement ete affichee. Une question close
 * sans que la reponse ait ete montree reste secrete.
 */
final class QuizPlayerHistory
{
    /**
     * @return array{wins: array<int, int>, questions: array<int, array<string, mixed>>}
     */
    public static function for(Quiz $quiz, QuizPlayer $player): array
    {
        $ordered = $quiz->orderedQuestions();
        $answers = QuizAnswer::where('quiz_player_id', $player->id)->get()->keyBy('quiz_question_id');
        $details = QuizQuestion::with(['options', 'round', 'draw'])
            ->whereKey($ordered->pluck('id')->all())
            ->whereHas('draw')
            ->get()
            ->keyBy('id');

        $questions = [];

        foreach ($ordered->values() as $index => $row) {
            $question = $details->get($row->id);

            if ($question === null) {
                continue;
            }

            $answer = $answers->get($question->id);

            $questions[] = [
                'question' => [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'type' => $question->type->value,
                    'options' => $question->options->map(fn (QuizOption $option) => [
                        'id' => $option->id,
                        'label' => $option->label,
                        'text' => $question->type === QuizQuestionType::TrueFalse ? $option->label : $option->text,
                    ])->values()->all(),
                    'closesAt' => null,
                    'durationSeconds' => $question->duration_seconds,
                    'roundName' => $question->round->name,
                    'roundPosition' => $question->round->position,
                    'position' => $index + 1,
                    'total' => $ordered->count(),
                ],
                'chosenOptionIds' => $answer?->selected_option_ids,
                'correctOptionIds' => $question->correctOptionIds(),
                'answered' => $answer !== null,
                'correct' => $answer?->is_correct,
                'won' => $question->draw?->winner_player_id === $player->id,
            ];
        }

        return [
            'wins' => array_values(array_map(
                fn (array $entry) => $entry['question']['position'],
                array_filter($questions, fn (array $entry) => $entry['won']),
            )),
            'questions' => $questions,
        ];
    }
}
