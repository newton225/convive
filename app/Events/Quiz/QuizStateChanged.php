<?php

namespace App\Events\Quiz;

use App\Models\Quiz;
use App\Support\Quiz\QuizStatePresenter;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * La partie a change (question lancee, close, reponse affichee, gagnant tire, fin) : l'ecran
 * projete et les telephones recoivent l'etat public entier. Diffuse tout de suite, sans file : la
 * latence compte. L'etat est calcule ici, dans le contexte de l'organisation, par le seul
 * presentateur qui decide de la visibilite de la bonne reponse.
 */
class QuizStateChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @var array<string, mixed>
     */
    public array $state;

    public string $channelName;

    public function __construct(Quiz $quiz)
    {
        $this->state = QuizStatePresenter::forScreen($quiz);
        $this->channelName = $quiz->channelName();
    }

    public function broadcastOn(): Channel
    {
        return new Channel($this->channelName);
    }

    public function broadcastAs(): string
    {
        return 'quiz.state';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->state;
    }
}
