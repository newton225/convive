<?php

namespace App\Events\Quiz;

use App\Models\Quiz;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Cache;

/**
 * Le nombre de reponses recues a la question ouverte, pour l'ecran projete. Regroupe : au plus une
 * diffusion par seconde et par jeu, quel que soit le nombre de reponses.
 */
class QuizAnswerCountChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public string $channelName, public int $questionId, public int $count) {}

    /**
     * Broadcast the count unless one already left during the current second.
     */
    public static function throttled(Quiz $quiz, int $questionId, int $count): void
    {
        if (Cache::add("quiz-answers-broadcast:{$quiz->channelName()}", true, 1)) {
            self::dispatch($quiz->channelName(), $questionId, $count);
        }
    }

    public function broadcastOn(): Channel
    {
        return new Channel($this->channelName);
    }

    public function broadcastAs(): string
    {
        return 'quiz.answers';
    }

    /**
     * @return array{questionId: int, count: int}
     */
    public function broadcastWith(): array
    {
        return ['questionId' => $this->questionId, 'count' => $this->count];
    }
}
