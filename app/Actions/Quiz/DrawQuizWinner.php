<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Enums\QuizPhase;
use App\Enums\RegistrationStatus;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizDraw;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Le tirage d'une question (spec, « Regles du jeu ») : un seul gagnant, tire au sort au serveur
 * parmi les reponses justes dont l'inscription est encore confirmee. Un invite peut gagner
 * plusieurs fois. Personne de juste : pas de gagnant, le lot reste a l'organisation, aucun report.
 * Dans une partie d'essai, les joueurs n'ont pas d'inscription : toute reponse juste participe.
 */
class DrawQuizWinner
{
    public function handle(Quiz $quiz, User $actor): QuizDraw
    {
        $draw = Cache::lock("quiz-host:{$quiz->channelName()}", 10)->block(5, function () use ($quiz, $actor) {
            $quiz->refresh();

            if ($quiz->phase !== QuizPhase::Revealed || $quiz->current_question_id === null) {
                throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.phase')]);
            }

            if (QuizDraw::where('quiz_question_id', $quiz->current_question_id)->exists()) {
                throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.phase')]);
            }

            $eligible = QuizAnswer::query()
                ->where('quiz_question_id', $quiz->current_question_id)
                ->where('is_correct', true)
                ->when(! $quiz->is_rehearsal, fn (Builder $answers) => $answers
                    ->whereHas('player.ticket.registration', fn (Builder $registration) => $registration->where('status', RegistrationStatus::Confirmed)))
                ->orderBy('id')
                ->pluck('quiz_player_id')
                ->all();

            $winner = $eligible === [] ? null : $eligible[random_int(0, count($eligible) - 1)];

            $draw = QuizDraw::create([
                'quiz_question_id' => $quiz->current_question_id,
                'winner_player_id' => $winner,
                'eligible_count' => count($eligible),
                'drawn_by_user_id' => $actor->id,
                'drawn_at' => now(),
            ]);

            $quiz->update(['phase' => QuizPhase::Drawn]);

            activity()
                ->performedOn($quiz->event)
                ->causedBy($actor)
                ->withProperties(['attributes' => [
                    'question_id' => $quiz->current_question_id,
                    'eligible_count' => count($eligible),
                    'winner_player_id' => $winner,
                ] + ($quiz->is_rehearsal ? ['rehearsal' => true] : [])])
                ->log(AuditLogType::QuizWinnerDrawn->value);

            return $draw;
        });

        QuizStateChanged::dispatch($quiz->refresh());

        return $draw;
    }
}
