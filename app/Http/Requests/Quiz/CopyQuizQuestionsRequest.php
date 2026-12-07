<?php

namespace App\Http\Requests\Quiz;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Validation\Rule;

/**
 * Copier les questions du jeu dans celui d'un autre evenement de l'organisation, non cloture (decision du
 * 2026-12-07).
 */
class CopyQuizQuestionsRequest extends QuizRequest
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

        return [
            'target_event_id' => [
                'required',
                'integer',
                Rule::notIn([$event instanceof Event ? $event->id : 0]),
                Rule::exists('events', 'id')->whereNot('status', EventStatus::Closed->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_event_id.not_in' => __('quiz.copy.errors.target'),
            'target_event_id.exists' => __('quiz.copy.errors.target'),
        ];
    }
}
