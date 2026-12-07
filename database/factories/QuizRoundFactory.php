<?php

namespace Database\Factories;

use App\Models\Quiz;
use App\Models\QuizRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizRound>
 */
class QuizRoundFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'name' => 'Manche '.fake()->numberBetween(1, 9),
            'position' => 1,
        ];
    }
}
