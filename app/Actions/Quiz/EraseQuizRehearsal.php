<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\User;
use App\Support\Quiz\QuizAudit;

/**
 * Efface la partie d'essai d'un evenement, a tout moment (decision du 2026-12-07) : ses questions de
 * demonstration, ses joueurs, leurs reponses et ses tirages. Le geste est journalise ; le vrai jeu
 * n'est jamais touche.
 */
class EraseQuizRehearsal
{
    public function handle(Event $event, User $actor): void
    {
        $players = Quiz::rehearsalOf($event)?->players()->count();

        if ($players === null) {
            return;
        }

        $this->delete($event);

        QuizAudit::record($event, $actor, AuditLogType::QuizRehearsalErased, ['players' => $players]);
    }

    /**
     * Delete the rehearsal without logging : the caller records what it does.
     */
    public function delete(Event $event): void
    {
        // Les cles etrangeres en cascade emportent manches, questions, options, joueurs, reponses et tirages.
        Quiz::where('event_id', $event->id)->where('is_rehearsal', true)->delete();
    }
}
