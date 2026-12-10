<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Enums\EventStatus;
use App\Enums\QuizPhase;
use App\Events\Quiz\QuizPlayerCountChanged;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Quiz;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Support\Quiz\QuizRanking;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Les gestes de l'animateur (spec, « Machine a etats ») : lancer la question suivante, la clore,
 * afficher la reponse, afficher le podium d'une manche puis le classement general, terminer. Un geste hors
 * de sa phase est refuse ; chaque geste est
 * journalise et diffuse aux telephones et a l'ecran projete.
 */
class HostQuiz
{
    /**
     * Open the next question not played yet, in round then question order.
     */
    public function openNext(Quiz $quiz, User $actor): QuizQuestion
    {
        return $this->locked($quiz, function () use ($quiz, $actor) {
            $this->ensureEventRunning($quiz);
            $this->ensurePhase($quiz, $quiz->phase->canOpenNext());

            // Une manche finie passe par son podium avant la suivante.
            if ($quiz->nextStep() === 'podium') {
                throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.podium_first')]);
            }

            $question = $quiz->nextQuestion();

            if ($question === null) {
                throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.none_left')]);
            }

            DB::transaction(function () use ($quiz, $question) {
                // Arrondi a la seconde superieure : les colonnes n'ont pas de fraction de seconde, une
                // troncature retrancherait jusqu'a une seconde a la tolerance promise a l'invite.
                $now = now()->ceilSecond();
                $question->update(['played_at' => $now]);
                $quiz->update([
                    'phase' => QuizPhase::Open,
                    'current_question_id' => $question->id,
                    'opened_at' => $now,
                    // A la milliseconde, pour departager les ex aequo.
                    'question_opened_ms' => now()->getTimestampMs(),
                    'closes_at' => $now->copy()->addSeconds($question->duration_seconds),
                    'started_at' => $quiz->started_at ?? $now,
                ]);
            });

            $this->record($quiz, $actor, AuditLogType::QuizQuestionOpened, ['question_id' => $question->id]);

            return $question;
        });
    }

    /**
     * Close the open question before the end of its countdown.
     */
    public function close(Quiz $quiz, User $actor): void
    {
        $this->locked($quiz, function () use ($quiz, $actor) {
            $this->ensurePhase($quiz, $quiz->phase === QuizPhase::Open);

            $now = now();
            $quiz->update([
                'phase' => QuizPhase::Closed,
                'closes_at' => $quiz->closes_at !== null && $quiz->closes_at->lessThan($now) ? $quiz->closes_at : $now->copy()->ceilSecond(),
            ]);

            $this->record($quiz, $actor, AuditLogType::QuizQuestionClosed, ['question_id' => $quiz->current_question_id]);
        });
    }

    /**
     * Show the correct answer. Refused while answers are still accepted, tolerance included :
     * sinon un telephone lirait la reponse a temps pour la donner.
     */
    public function reveal(Quiz $quiz, User $actor): void
    {
        $this->locked($quiz, function () use ($quiz, $actor) {
            $this->ensurePhase($quiz, in_array($quiz->phase, [QuizPhase::Open, QuizPhase::Closed], true));

            if ($quiz->closes_at === null || now()->lessThanOrEqualTo($quiz->closes_at->copy()->addSeconds(Quiz::GraceSeconds))) {
                throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.reveal_early')]);
            }

            DB::transaction(function () use ($quiz) {
                $quiz->currentQuestion?->update(['revealed_at' => now()]);
                $quiz->update(['phase' => QuizPhase::Revealed]);
            });

            $this->record($quiz, $actor, AuditLogType::QuizAnswerRevealed, ['question_id' => $quiz->current_question_id]);
        });
    }

    /**
     * Show the three best of the round just finished, and freeze them.
     */
    public function showPodium(Quiz $quiz, User $actor): void
    {
        $this->locked($quiz, function () use ($quiz, $actor) {
            $this->ensurePhase($quiz, $quiz->phase === QuizPhase::Revealed && $quiz->nextStep() === 'podium');

            $roundId = (int) $quiz->currentQuestion?->quiz_round_id;

            DB::transaction(function () use ($quiz, $roundId) {
                QuizRanking::award($quiz, $roundId);
                $quiz->update(['phase' => QuizPhase::Podium]);
            });

            $this->record($quiz, $actor, AuditLogType::QuizPodiumShown, ['round_id' => $roundId]);
        });
    }

    /**
     * Show the three best of the whole game, once every round has had its podium.
     */
    public function showRanking(Quiz $quiz, User $actor): void
    {
        $this->locked($quiz, function () use ($quiz, $actor) {
            $this->ensurePhase($quiz, $quiz->phase === QuizPhase::Podium && $quiz->nextStep() === 'ranking');

            DB::transaction(function () use ($quiz) {
                QuizRanking::award($quiz, null);
                $quiz->update(['phase' => QuizPhase::Ranking]);
            });

            $this->record($quiz, $actor, AuditLogType::QuizPodiumShown, ['general' => true]);
        });
    }

    /**
     * End the game : the remaining questions can no longer be opened.
     */
    public function end(Quiz $quiz, User $actor): void
    {
        $this->locked($quiz, function () use ($quiz, $actor) {
            $this->ensurePhase($quiz, $quiz->phase !== QuizPhase::Ended);

            DB::transaction(function () use ($quiz) {
                QuizRanking::awardAll($quiz);
                $quiz->update(['phase' => QuizPhase::Ended, 'ended_at' => now()]);
            });

            $this->record($quiz, $actor, AuditLogType::QuizEnded, []);
        });
    }

    /**
     * Unbind a ticket from its phone (lost or dead phone) : it may join again from another one.
     */
    public function releasePlayer(QuizPlayer $player, User $actor): void
    {
        $player->update(['device_token_hash' => null, 'released_at' => now()]);

        activity()
            ->performedOn($player->quiz->event)
            ->causedBy($actor)
            ->withProperties(['attributes' => ['ticket_id' => $player->ticket_id]])
            ->log(AuditLogType::QuizPlayerReleased->value);

        QuizPlayerCountChanged::announce($player->quiz);
    }

    /**
     * Record that a podium place received its prize, after the team checked the ticket. Un second
     * geste ne change rien : la premiere remise fait foi.
     */
    public function markHandedOut(QuizAward $award, User $actor): void
    {
        if ($award->quiz_player_id === null || $award->handed_out_at !== null) {
            return;
        }

        $award->update(['handed_out_at' => now(), 'handed_out_by_user_id' => $actor->id]);

        activity()
            ->performedOn($award->quiz->event)
            ->causedBy($actor)
            ->withProperties(['attributes' => ['scope' => $award->scope, 'rank' => $award->rank, 'winner_player_id' => $award->quiz_player_id]])
            ->log(AuditLogType::QuizPrizeHandedOut->value);
    }

    /**
     * Run a gesture under the quiz lock, then broadcast the new state. Deux onglets d'animation qui
     * cliquent en meme temps jouent l'un apres l'autre, et le second est refuse par sa phase.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $gesture
     * @return TResult
     */
    private function locked(Quiz $quiz, callable $gesture): mixed
    {
        $result = Cache::lock("quiz-host:{$quiz->channelName()}", 10)->block(5, function () use ($quiz, $gesture) {
            $quiz->refresh();

            return $gesture();
        });

        QuizStateChanged::dispatch($quiz->refresh());

        return $result;
    }

    private function ensurePhase(Quiz $quiz, bool $allowed): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.phase')]);
        }
    }

    private function ensureEventRunning(Quiz $quiz): void
    {
        $event = $quiz->event;

        if ($event->status === EventStatus::Closed || ! $event->isPublished()) {
            throw ValidationException::withMessages(['quiz' => __('quiz.host.errors.event_closed')]);
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(Quiz $quiz, User $actor, AuditLogType $type, array $properties): void
    {
        activity()
            ->performedOn($quiz->event)
            ->causedBy($actor)
            // Un geste de la partie d'essai se lit comme tel au journal.
            ->withProperties(['attributes' => $properties + ($quiz->is_rehearsal ? ['rehearsal' => true] : [])])
            ->log($type->value);
    }
}
