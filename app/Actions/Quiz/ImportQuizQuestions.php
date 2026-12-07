<?php

namespace App\Actions\Quiz;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Support\Quiz\QuizImportRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajoute au jeu les questions lues d'un import (spec, « Importation ») : jamais n'ecrase, et rien
 * n'est ajoute tant qu'une ligne porte une erreur. Une manche se retrouve par son nom, ou se cree.
 */
class ImportQuizQuestions
{
    private const Duplicate = 'quiz.import.errors.duplicate';

    public function __construct(private SaveQuizQuestion $save) {}

    /**
     * Mark each row whose question is already in the quiz, or earlier in the same import : un jeu
     * n'a jamais deux fois la meme question (decision du 2026-12-07).
     *
     * @param  array<int, QuizImportRow>  $rows
     * @return array<int, QuizImportRow>
     */
    public function flagDuplicates(Quiz $quiz, array $rows): array
    {
        $seen = array_flip($quiz->promptKeys());

        foreach ($rows as $row) {
            $key = QuizQuestion::promptKey($row->prompt);

            if ($key === '') {
                continue;
            }

            if (isset($seen[$key]) && ! in_array(self::Duplicate, $row->errors, true)) {
                $row->errors[] = self::Duplicate;
            }

            $seen[$key] = true;
        }

        return $rows;
    }

    /**
     * @param  array<int, QuizImportRow>  $rows
     */
    public function handle(Quiz $quiz, array $rows): int
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['import' => __('quiz.import.empty')]);
        }

        if (array_filter($this->flagDuplicates($quiz, $rows), fn (QuizImportRow $row) => ! $row->isValid()) !== []) {
            throw ValidationException::withMessages(['import' => __('quiz.import.fix_first')]);
        }

        return DB::transaction(function () use ($quiz, $rows) {
            $rounds = [];

            foreach ($rows as $row) {
                $round = $rounds[$row->round] ??= QuizRound::firstOrCreate(
                    ['quiz_id' => $quiz->id, 'name' => $row->round],
                    ['position' => (int) $quiz->rounds()->max('position') + 1],
                );

                $this->save->handle($round, [
                    'type' => (string) $row->type?->value,
                    'prompt' => $row->prompt,
                    'duration_seconds' => $row->durationSeconds,
                    'options' => array_map(fn (array $option) => [
                        'text' => $option['text'],
                        'is_correct' => $option['isCorrect'],
                    ], $row->options),
                ]);
            }

            return count($rows);
        });
    }
}
