<?php

namespace App\Actions\Quiz;

use App\Enums\QuizPhase;
use App\Events\Quiz\QuizPlayerCountChanged;
use App\Exceptions\QuizJoinRefused;
use App\Models\Quiz;
use App\Models\QuizPlayer;
use App\Models\QuizRehearsalCard;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Un telephone rejoint la partie d'essai : avec un prenom quand l'essai n'a pas de cartes, sinon en
 * scannant une carte fictive, avec les memes refus que le jour J (pas entree, deja liee, QR inconnu).
 * Rend le jeton d'appareil en clair, une seule fois : seule son empreinte est gardee.
 */
class JoinQuizRehearsal
{
    /**
     * Au-dela, l'essai ne sert plus a repeter : c'est une salle entiere qui joue sans billet.
     */
    public const MaxPlayers = 200;

    /**
     * @param  QuizPlayer|null  $current  le joueur d'essai que ce telephone portait deja : changer de
     *                                    prenom ou de carte ne cree pas un second joueur.
     *
     * @throws QuizJoinRefused
     */
    public function handle(Quiz $rehearsal, ?string $name, ?string $cardCode, ?QuizPlayer $current = null): string
    {
        if ($rehearsal->phase === QuizPhase::Ended) {
            throw new QuizJoinRefused(QuizJoinRefused::Ended);
        }

        $card = $this->card($rehearsal, $cardCode);

        if ($card === null && trim((string) $name) === '') {
            throw new QuizJoinRefused(QuizJoinRefused::InvalidTicket);
        }

        $bound = $card === null ? null : QuizPlayer::where('rehearsal_card_id', $card->id)->first();

        if ($bound !== null && $bound->id !== $current?->id) {
            throw new QuizJoinRefused(QuizJoinRefused::AlreadyBound);
        }

        $token = bin2hex(random_bytes(32));
        $attributes = [
            'display_name' => $card->name ?? trim((string) $name),
            'rehearsal_card_id' => $card?->id,
            'device_token_hash' => QuizPlayer::hashToken($token),
            'joined_at' => now(),
        ];

        if ($current !== null) {
            $current->update($attributes);

            return $token;
        }

        if ($rehearsal->players()->count() >= self::MaxPlayers) {
            throw new QuizJoinRefused(QuizJoinRefused::Full);
        }

        try {
            QuizPlayer::create(['quiz_id' => $rehearsal->id, 'ticket_id' => null] + $attributes);
        } catch (UniqueConstraintViolationException) {
            // Deux telephones sur la meme carte au meme instant : la contrainte unique tranche.
            throw new QuizJoinRefused(QuizJoinRefused::AlreadyBound);
        }

        QuizPlayerCountChanged::announce($rehearsal);

        return $token;
    }

    /**
     * The card scanned, when this rehearsal plays with cards.
     *
     * @throws QuizJoinRefused
     */
    private function card(Quiz $rehearsal, ?string $code): ?QuizRehearsalCard
    {
        if (! $rehearsal->rehearsalCards()->exists()) {
            return null;
        }

        $card = $code === null ? null : $rehearsal->rehearsalCards()->where('code', $code)->first();

        if ($card === null) {
            throw new QuizJoinRefused(QuizJoinRefused::InvalidTicket);
        }

        if ($rehearsal->requires_arrival && $card->entered_at === null) {
            throw new QuizJoinRefused(QuizJoinRefused::NotArrived);
        }

        return $card;
    }
}
