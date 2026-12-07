<?php

namespace App\Actions\Quiz;

use App\Enums\QuizPhase;
use App\Exceptions\QuizJoinRefused;
use App\Models\Quiz;
use App\Models\QuizPlayer;

/**
 * Un telephone rejoint la partie d'essai avec un prenom, sans billet (decision du 2026-12-07). Rend le
 * jeton d'appareil en clair, une seule fois : seule son empreinte est gardee, comme pour le vrai jeu.
 */
class JoinQuizRehearsal
{
    /**
     * Au-dela, l'essai ne sert plus a repeter : c'est une salle entiere qui joue sans billet.
     */
    public const MaxPlayers = 200;

    /**
     * @param  QuizPlayer|null  $current  le joueur d'essai que ce telephone portait deja : changer de
     *                                    prenom ne cree pas un second joueur.
     *
     * @throws QuizJoinRefused
     */
    public function handle(Quiz $rehearsal, string $name, ?QuizPlayer $current = null): string
    {
        if ($rehearsal->phase === QuizPhase::Ended) {
            throw new QuizJoinRefused(QuizJoinRefused::Ended);
        }

        $token = bin2hex(random_bytes(32));
        $attributes = ['display_name' => $name, 'device_token_hash' => QuizPlayer::hashToken($token), 'joined_at' => now()];

        if ($current !== null) {
            $current->update($attributes);

            return $token;
        }

        if ($rehearsal->players()->count() >= self::MaxPlayers) {
            throw new QuizJoinRefused(QuizJoinRefused::Full);
        }

        QuizPlayer::create(['quiz_id' => $rehearsal->id, 'ticket_id' => null] + $attributes);

        return $token;
    }
}
