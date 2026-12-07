<?php

namespace App\Actions\Quiz;

use App\Models\Quiz;
use App\Models\QuizQuestion;

/**
 * Donne la meme duree a toutes les questions du jeu, ou a celles d'une manche. Une question deja jouee
 * garde la sienne : le journal de son tirage doit rester vrai (spec, « Garde-fous »).
 */
class SetQuizDurations
{
    /**
     * @return int the number of questions changed
     */
    public function handle(Quiz $quiz, int $seconds, ?int $roundId = null): int
    {
        return QuizQuestion::query()
            ->whereIn('quiz_round_id', $quiz->rounds()->when($roundId !== null, fn ($rounds) => $rounds->whereKey($roundId))->select('id'))
            ->whereNull('played_at')
            ->update(['duration_seconds' => $seconds]);
    }
}
