<?php

namespace App\Support\Quiz;

use App\Enums\QuizPhase;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Ticket;

/**
 * L'adresse du bouton « Jouer » d'un billet, la meme sur la page du billet seul et sur la page du
 * dossier. Nulle tant que l'evenement n'a pas de jeu avec des questions, ou une fois le jeu termine.
 */
final class QuizPlayLink
{
    public static function for(Event $event, Ticket $ticket): ?string
    {
        $quiz = Quiz::existingFor($event);

        if ($quiz === null || $quiz->phase === QuizPhase::Ended || ! $quiz->questions()->exists()) {
            return null;
        }

        return QuizDeviceCookie::path($event).'?'.http_build_query(['ticket' => $ticket->id, 'signature' => $ticket->shareSignature()]);
    }
}
