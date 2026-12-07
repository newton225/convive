<?php

namespace App\Http\Requests\Quiz;

use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Validation\Rule;

/**
 * Changer en une fois la duree des questions du jeu, ou d'une seule manche (decision du 2026-12-07).
 */
class UpdateQuizDurationsRequest extends QuizRequest
{
    protected function ability(): string
    {
        return 'manage';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $event = $this->route('event');
        $quizId = $event instanceof Event ? Quiz::where('event_id', $event->id)->value('id') : null;

        return [
            'duration_seconds' => ['required', 'integer', 'between:'.QuizQuestion::MinDuration.','.QuizQuestion::MaxDuration],
            'quiz_round_id' => ['nullable', 'integer', Rule::exists('quiz_rounds', 'id')->where('quiz_id', $quizId ?? 0)],
        ];
    }
}
