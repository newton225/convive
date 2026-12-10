<?php

namespace App\Support\Quiz;

use App\Enums\RegistrationStatus;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAward;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Le classement (decision du 2026-12-10) : un point par bonne reponse a une question dont la reponse a
 * ete affichee ; a egalite, le plus petit temps cumule sur ses reponses justes. Seules les inscriptions
 * encore confirmees comptent (la partie d'essai n'en a pas).
 */
final class QuizRanking
{
    /**
     * Get every scoring player of a round, or of the whole game, best first.
     *
     * @return Collection<int, array{playerId: int, points: int<0, max>, totalMs: int}>
     */
    public static function standings(Quiz $quiz, ?int $roundId = null): Collection
    {
        return QuizAnswer::query()
            ->where('is_correct', true)
            ->whereHas('question', fn (Builder $question) => $question
                ->whereNotNull('revealed_at')
                ->whereHas('round', fn (Builder $round) => $round
                    ->where('quiz_id', $quiz->id)
                    ->when($roundId !== null, fn (Builder $one) => $one->whereKey($roundId))))
            ->when(! $quiz->is_rehearsal, fn (Builder $answers) => $answers
                ->whereHas('player.ticket.registration', fn (Builder $registration) => $registration->where('status', RegistrationStatus::Confirmed)))
            ->get(['quiz_player_id', 'response_ms'])
            ->groupBy('quiz_player_id')
            ->map(fn (Collection $answers, int $playerId) => [
                'playerId' => $playerId,
                'points' => $answers->count(),
                'totalMs' => (int) $answers->sum('response_ms'),
            ])
            // Points d'abord, rapidite ensuite ; le numero du joueur tranche une egalite parfaite.
            ->sortBy([['points', 'desc'], ['totalMs', 'asc'], ['playerId', 'asc']])
            ->values();
    }

    /**
     * Freeze the podium of a round, or the general one. Un podium deja annonce ne bouge plus.
     */
    public static function award(Quiz $quiz, ?int $roundId): void
    {
        $scope = $roundId === null ? QuizAward::General : QuizAward::scopeForRound($roundId);

        if (QuizAward::where('quiz_id', $quiz->id)->where('scope', $scope)->exists()) {
            return;
        }

        foreach (self::standings($quiz, $roundId)->take(QuizAward::Places) as $index => $standing) {
            QuizAward::create([
                'quiz_id' => $quiz->id,
                'quiz_round_id' => $roundId,
                'scope' => $scope,
                'rank' => $index + 1,
                'quiz_player_id' => $standing['playerId'],
                'points' => $standing['points'],
                'total_ms' => $standing['totalMs'],
            ]);
        }
    }

    /**
     * Freeze every podium still missing when the game ends, early or not.
     */
    public static function awardAll(Quiz $quiz): void
    {
        $rounds = self::playedRounds($quiz);

        foreach ($rounds as $round) {
            self::award($quiz, $round->id);
        }

        // Avec une seule manche jouee, son podium est le classement du jeu.
        if ($rounds->count() > 1) {
            self::award($quiz, null);
        }
    }

    /**
     * Get the rounds with at least one answer shown, in playing order.
     *
     * @return Collection<int, QuizRound>
     */
    public static function playedRounds(Quiz $quiz): Collection
    {
        return QuizRound::query()
            ->where('quiz_id', $quiz->id)
            ->whereIn('id', QuizQuestion::query()->whereNotNull('revealed_at')->select('quiz_round_id'))
            ->orderBy('position')
            ->get();
    }
}
