<?php

namespace Database\Factories;

use App\Models\Quiz;
use App\Models\QuizPlayer;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<QuizPlayer>
 */
class QuizPlayerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'ticket_id' => Ticket::factory(),
            'device_token_hash' => QuizPlayer::hashToken(Str::random(40)),
            'joined_at' => now(),
        ];
    }

    /**
     * Play with the given ticket.
     */
    public function forTicket(Ticket $ticket): static
    {
        return $this->state(fn () => ['ticket_id' => $ticket->id]);
    }

    /**
     * Bind the player to a known device token.
     */
    public function withDeviceToken(string $token): static
    {
        return $this->state(fn () => ['device_token_hash' => QuizPlayer::hashToken($token)]);
    }
}
