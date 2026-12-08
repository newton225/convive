<?php

namespace App\Actions\Quiz;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Support\Quiz\QuizImportRow;
use Illuminate\Validation\ValidationException;

/**
 * Copie les manches et les questions d'un jeu dans celui d'un autre evenement (decision du 2026-12-07).
 * Les questions arrivent a neuf, jamais jouees ; les reponses, les tirages et les joueurs restent au jeu
 * d'origine. La copie passe par l'import : memes regles, refus des doublons, tout ou rien.
 */
class CopyQuizQuestions
{
    public function __construct(private ImportQuizQuestions $import) {}

    /**
     * @param  int|null  $limit  les premieres questions seulement ; nul : toutes
     * @return int the number of questions copied
     */
    public function handle(Quiz $source, Quiz $target, ?int $limit = null): int
    {
        $questions = $source->orderedQuestions();

        if ($limit !== null) {
            $questions = $questions->take($limit);
        }

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['target_event_id' => __('quiz.copy.errors.empty')]);
        }

        $rows = $questions->values()->map(fn (QuizQuestion $question, int $index) => new QuizImportRow(
            round: $question->round->name,
            prompt: $question->prompt,
            type: $question->type,
            options: $question->options->sortBy('position')->map(fn ($option) => [
                'label' => $option->label,
                'text' => $option->text,
                'isCorrect' => (bool) $option->is_correct,
            ])->values()->all(),
            durationSeconds: $question->duration_seconds,
            line: $index + 1,
        ))->all();

        $duplicates = count(array_filter(
            $this->import->flagDuplicates($target, $rows),
            fn (QuizImportRow $row) => in_array('quiz.import.errors.duplicate', $row->errors, true),
        ));

        if ($duplicates > 0) {
            throw ValidationException::withMessages([
                'target_event_id' => trans_choice('quiz.copy.errors.duplicates', $duplicates, ['count' => $duplicates]),
            ]);
        }

        return $this->import->handle($target, $rows);
    }
}
