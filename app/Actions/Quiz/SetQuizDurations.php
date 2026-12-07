<?php

namespace App\Actions\Quiz;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Validation\ValidationException;

/**
 * Donne la meme duree a toutes les questions du jeu, ou a celles qui ont ete cochees, d'une ou plusieurs
 * manches. Une question deja jouee garde la sienne : le journal de son tirage doit rester vrai (spec,
 * « Garde-fous »).
 */
class SetQuizDurations
{
    /**
     * @param  array<int, int>|null  $questionIds  null : toutes les questions du jeu
     * @return int the number of questions changed
     */
    public function handle(Quiz $quiz, int $seconds, ?array $questionIds = null): int
    {
        $questions = QuizQuestion::query()->whereIn('quiz_round_id', $quiz->rounds()->select('id'));

        if ($questionIds !== null) {
            $questionIds = array_values(array_unique($questionIds));

            // Une question d'un autre jeu ne se touche pas, et la demande entiere est refusee plutot que
            // d'en appliquer une partie en silence.
            if ((clone $questions)->whereKey($questionIds)->count() !== count($questionIds)) {
                throw ValidationException::withMessages(['question_ids' => __('quiz.editor.durations.unknown')]);
            }

            $questions->whereKey($questionIds);
        }

        return $questions->whereNull('played_at')->update(['duration_seconds' => $seconds]);
    }
}
