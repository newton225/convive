<?php

namespace App\Enums;

/**
 * Ou en est la partie (spec du jeu de questions, « Machine a etats ») : un geste de l'animateur
 * hors de sa phase est refuse au serveur. Podium : les trois premiers de la manche sont affiches ;
 * Ranking : ceux du jeu entier.
 */
enum QuizPhase: string
{
    case Idle = 'idle';
    case Open = 'open';
    case Closed = 'closed';
    case Revealed = 'revealed';
    case Podium = 'podium';
    case Ranking = 'ranking';
    case Ended = 'ended';

    /**
     * Determine whether a question may be opened from this phase.
     */
    public function canOpenNext(): bool
    {
        return in_array($this, [self::Idle, self::Revealed, self::Podium], true);
    }

    /**
     * Determine whether the answer of the current question is public.
     */
    public function showsAnswer(): bool
    {
        return in_array($this, [self::Revealed, self::Podium, self::Ranking], true);
    }
}
