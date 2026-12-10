<?php

namespace App\Support\Quiz;

use App\Enums\QuizPhase;
use App\Models\Quiz;
use App\Models\QuizAward;
use App\Models\QuizRound;

/**
 * Les podiums tels que la salle les voit (decision du 2026-12-10) : celui de la manche qui vient de
 * finir, le classement general, ou tous a la fin du jeu. Seulement le nom, la table et les points.
 */
final class QuizPodiums
{
    /**
     * @return array<int, array{roundName: string|null, entries: array<int, array{rank: int, name: string, tableNumber: int|null, points: int}>}>
     */
    public static function visible(Quiz $quiz): array
    {
        $rounds = self::visibleRounds($quiz);

        if ($rounds === []) {
            return [];
        }

        $awards = QuizAward::where('quiz_id', $quiz->id)
            ->with('player.ticket.registration.tableAssignment.seatingTable')
            ->orderBy('rank')
            ->get();

        $podiums = [];

        foreach ($rounds as $round) {
            $scope = $round === null ? QuizAward::General : QuizAward::scopeForRound($round->id);
            $entries = [];

            foreach ($awards->where('scope', $scope) as $award) {
                if ($award->player === null) {
                    continue;
                }

                $entries[] = [
                    'rank' => $award->rank,
                    'name' => $award->player->displayName(),
                    'tableNumber' => $award->player->tableNumber(),
                    'points' => $award->points,
                ];
            }

            $podiums[] = ['roundName' => $round?->name, 'entries' => $entries];
        }

        return $podiums;
    }

    /**
     * The rounds whose podium shows now ; null stands for the general ranking.
     *
     * @return array<int, QuizRound|null>
     */
    private static function visibleRounds(Quiz $quiz): array
    {
        if ($quiz->phase === QuizPhase::Podium) {
            $round = $quiz->currentQuestion()->first()?->round;

            return $round === null ? [] : [$round];
        }

        if ($quiz->phase === QuizPhase::Ranking) {
            return [null];
        }

        if ($quiz->phase !== QuizPhase::Ended) {
            return [];
        }

        $rounds = QuizRanking::playedRounds($quiz)->all();

        // A la fin : chaque manche jouee, puis le general quand il y en a eu plusieurs.
        return count($rounds) > 1 ? [...$rounds, null] : $rounds;
    }
}
