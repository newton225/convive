<?php

namespace Database\Factories;

use App\Enums\QuizQuestionType;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Par defaut un choix unique de quatre options, la troisieme (C) juste.
 *
 * @extends Factory<QuizQuestion>
 */
class QuizQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_round_id' => QuizRound::factory(),
            'position' => 1,
            'type' => QuizQuestionType::Single,
            'prompt' => 'Quel prophete a confronte le roi David ?',
            'duration_seconds' => QuizQuestion::DefaultDuration,
        ];
    }

    /**
     * A single choice question whose given label is correct.
     */
    public function single(string $correct = 'C'): static
    {
        return $this->state(fn () => ['type' => QuizQuestionType::Single])
            ->afterCreating(fn (QuizQuestion $question) => $this->options($question, ['A', 'B', 'C', 'D'], [$correct]));
    }

    /**
     * A multiple choice question whose given labels are correct.
     *
     * @param  array<int, string>  $correct
     */
    public function multiple(array $correct = ['B', 'C', 'D']): static
    {
        return $this->state(fn () => ['type' => QuizQuestionType::Multiple])
            ->afterCreating(fn (QuizQuestion $question) => $this->options($question, ['A', 'B', 'C', 'D'], $correct));
    }

    /**
     * A true or false question.
     */
    public function trueFalse(bool $answer = true): static
    {
        return $this->state(fn () => ['type' => QuizQuestionType::TrueFalse])
            ->afterCreating(fn (QuizQuestion $question) => $this->options($question, ['Vrai', 'Faux'], [$answer ? 'Vrai' : 'Faux']));
    }

    /**
     * Mark the question as already played.
     */
    public function played(): static
    {
        return $this->state(fn () => ['played_at' => now()]);
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<int, string>  $correct
     */
    private function options(QuizQuestion $question, array $labels, array $correct): void
    {
        foreach ($labels as $position => $label) {
            QuizOption::create([
                'quiz_question_id' => $question->id,
                'label' => $label,
                'text' => 'Proposition '.$label,
                'is_correct' => in_array($label, $correct, true),
                'position' => $position + 1,
            ]);
        }
    }
}
