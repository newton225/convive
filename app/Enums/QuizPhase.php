<?php

namespace App\Enums;

/**
 * Ou en est la partie (spec du jeu de questions, « Machine a etats ») : un geste de l'animateur
 * hors de sa phase est refuse au serveur.
 */
enum QuizPhase: string
{
    case Idle = 'idle';
    case Open = 'open';
    case Closed = 'closed';
    case Revealed = 'revealed';
    case Drawn = 'drawn';
    case Ended = 'ended';

    /**
     * Determine whether the next question may be opened from this phase.
     */
    public function canOpenNext(): bool
    {
        return in_array($this, [self::Idle, self::Revealed, self::Drawn], true);
    }
}
