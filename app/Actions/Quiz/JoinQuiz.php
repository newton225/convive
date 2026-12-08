<?php

namespace App\Actions\Quiz;

use App\Enums\QuizPhase;
use App\Enums\RegistrationStatus;
use App\Events\Quiz\QuizPlayerCountChanged;
use App\Exceptions\QuizJoinRefused;
use App\Models\Quiz;
use App\Models\QuizPlayer;
use App\Models\Ticket;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Un billet rejoint le jeu depuis un telephone (spec, « Cote invite ») : billet confirme de cet
 * evenement, entre a la porte quand le jeu l'exige, et jamais deja lie a un autre telephone. Rend
 * le jeton d'appareil en clair, une seule fois : seule son empreinte est gardee.
 */
class JoinQuiz
{
    /**
     * @param  QuizPlayer|null  $current  le joueur que ce telephone portait deja : changer de
     *                                    billet sur le meme telephone libere le precedent, sinon il
     *                                    resterait lie a un cookie qui n'existe plus.
     *
     * @throws QuizJoinRefused
     */
    public function handle(Quiz $quiz, Ticket $ticket, ?QuizPlayer $current = null): string
    {
        $ticket->loadMissing('registration', 'arrival');

        if ($quiz->phase === QuizPhase::Ended) {
            throw new QuizJoinRefused(QuizJoinRefused::Ended);
        }

        if ($ticket->registration->event_id !== $quiz->event_id || $ticket->registration->status !== RegistrationStatus::Confirmed) {
            throw new QuizJoinRefused(QuizJoinRefused::NotConfirmed);
        }

        if ($quiz->requires_arrival && $ticket->arrival === null) {
            throw new QuizJoinRefused(QuizJoinRefused::NotArrived);
        }

        $token = bin2hex(random_bytes(32));
        $hash = QuizPlayer::hashToken($token);

        try {
            DB::transaction(function () use ($quiz, $ticket, $current, $hash) {
                $player = QuizPlayer::where('quiz_id', $quiz->id)->where('ticket_id', $ticket->id)->lockForUpdate()->first();

                if ($player !== null && $player->device_token_hash !== null && $player->id !== $current?->id) {
                    throw new QuizJoinRefused(QuizJoinRefused::AlreadyBound);
                }

                if ($current !== null && $current->id !== $player?->id) {
                    $current->update(['device_token_hash' => null, 'released_at' => now()]);
                }

                if ($player === null) {
                    QuizPlayer::create(['quiz_id' => $quiz->id, 'ticket_id' => $ticket->id, 'device_token_hash' => $hash, 'joined_at' => now()]);
                } else {
                    $player->update(['device_token_hash' => $hash, 'joined_at' => now()]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Deux telephones sur le meme billet au meme instant : la contrainte unique tranche.
            throw new QuizJoinRefused(QuizJoinRefused::AlreadyBound);
        }

        QuizPlayerCountChanged::announce($quiz);

        return $token;
    }
}
