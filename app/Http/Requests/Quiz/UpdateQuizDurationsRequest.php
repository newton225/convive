<?php

namespace App\Http\Requests\Quiz;

use App\Models\QuizQuestion;

/**
 * Changer en une fois la duree des questions du jeu, toutes ou celles qui ont ete cochees (decision du
 * 2026-12-07). Que chaque question cochee appartienne bien a ce jeu se verifie dans `SetQuizDurations`.
 */
class UpdateQuizDurationsRequest extends QuizRequest
{
    protected function ability(): string
    {
        return 'manage';
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'duration_seconds' => ['required', 'integer', 'between:'.QuizQuestion::MinDuration.','.QuizQuestion::MaxDuration],
            'question_ids' => ['nullable', 'array', 'min:1', 'max:1000'],
            'question_ids.*' => ['integer', 'distinct'],
        ];
    }
}
