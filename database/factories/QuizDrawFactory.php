<?php

namespace Database\Factories;

use App\Models\QuizDraw;
use App\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizDraw>
 */
class QuizDrawFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_question_id' => QuizQuestion::factory(),
            'winner_player_id' => null,
            'eligible_count' => 0,
            'drawn_by_user_id' => 1,
            'drawn_at' => now(),
        ];
    }
}
