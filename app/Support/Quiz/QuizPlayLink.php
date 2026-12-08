<?php

namespace App\Support\Quiz;

use App\Enums\QuizPhase;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Ticket;

/**
 * Le bouton « Jouer » d'un billet, le meme sur la page du billet seul et sur la page du dossier : son
 * adresse, et si la consigne doit parler du passage a l'entree. Adresse nulle tant que l'evenement n'a
 * pas de jeu avec des questions, ou une fois le jeu termine.
 */
final class QuizPlayLink
{
    /**
     * @return array{quizUrl: string|null, quizRequiresArrival: bool}
     */
    public static function for(Event $event, Ticket $ticket): array
    {
        $quiz = Quiz::existingFor($event);

        if ($quiz === null || $quiz->phase === QuizPhase::Ended || ! $quiz->questions()->exists()) {
            return ['quizUrl' => null, 'quizRequiresArrival' => false];
        }

        return [
            'quizUrl' => QuizDeviceCookie::path($event).'?'.http_build_query(['ticket' => $ticket->id, 'signature' => $ticket->shareSignature()]),
            'quizRequiresArrival' => $quiz->requires_arrival,
        ];
    }
}
