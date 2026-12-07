<?php

namespace Database\Factories;

use App\Enums\QuizPhase;
use App\Models\Event;
use App\Models\Quiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory()->published(),
            'requires_arrival' => true,
            'phase' => QuizPhase::Idle,
        ];
    }

    /**
     * Let confirmed tickets play without having been scanned at the door.
     */
    public function withoutArrival(): static
    {
        return $this->state(fn () => ['requires_arrival' => false]);
    }
}
