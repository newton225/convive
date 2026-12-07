<?php

namespace App\Http\Requests\Quiz;

/**
 * Les reglages du jeu : exiger ou non que le billet soit passe a l'entree.
 */
class UpdateQuizSettingsRequest extends QuizRequest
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
            'requires_arrival' => ['required', 'boolean'],
        ];
    }
}
