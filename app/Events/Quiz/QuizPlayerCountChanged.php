<?php

namespace App\Events\Quiz;

use App\Models\Quiz;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le nombre de telephones qui jouent, pour l'ecran projete (decision du 2026-12-08) : un nombre, jamais
 * de nom. Pas de regroupement : une diffusion sautee laisserait un total faux jusqu'a la suivante.
 */
class QuizPlayerCountChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public string $channelName, public int $count) {}

    /**
     * Broadcast the current count. Le direct injoignable n'empeche jamais de rejoindre le jeu.
     */
    public static function announce(Quiz $quiz): void
    {
        rescue(fn () => self::dispatch($quiz->channelName(), $quiz->joinedPlayerCount()));
    }

    public function broadcastOn(): Channel
    {
        return new Channel($this->channelName);
    }

    public function broadcastAs(): string
    {
        return 'quiz.players';
    }

    /**
     * @return array{count: int}
     */
    public function broadcastWith(): array
    {
        return ['count' => $this->count];
    }
}
