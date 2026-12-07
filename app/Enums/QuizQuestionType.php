<?php

namespace App\Enums;

/**
 * Les trois formes de question du jeu. Vrai ou faux est un choix unique a deux options : il garde
 * le meme chemin de correction.
 */
enum QuizQuestionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';
    case TrueFalse = 'true_false';

    /**
     * Determine whether exactly one option must be correct.
     */
    public function hasSingleAnswer(): bool
    {
        return $this !== self::Multiple;
    }
}
