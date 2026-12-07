<?php

namespace Database\Factories;

use App\Models\QuizAnswer;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizAnswer>
 */
class QuizAnswerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_player_id' => QuizPlayer::factory(),
            'quiz_question_id' => QuizQuestion::factory(),
            'selected_option_ids' => [],
            'is_correct' => false,
            'received_at' => now(),
        ];
    }

    /**
     * Mark the answer as correct.
     */
    public function correct(): static
    {
        return $this->state(fn () => ['is_correct' => true]);
    }
}
