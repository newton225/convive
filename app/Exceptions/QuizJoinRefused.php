<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Un billet ne peut pas rejoindre le jeu. Le motif est une cle de `lang/{fr,en}/quiz.php`
 * (`quiz.guest.refused.*`), lue par la page de l'invite pour lui dire quoi faire.
 */
class QuizJoinRefused extends RuntimeException
{
    public const NotArrived = 'not_arrived';

    public const AlreadyBound = 'already_bound';

    public const NotConfirmed = 'not_confirmed';

    public const Ended = 'ended';

    public const InvalidTicket = 'invalid_ticket';

    /**
     * La partie d'essai a deja son nombre maximal de joueurs.
     */
    public const Full = 'full';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Quiz join refused: {$reason}");
    }
}
