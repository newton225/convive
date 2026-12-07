<?php

namespace App\Http\Requests\Quiz;

/**
 * Creer ou renommer une manche.
 */
class SaveQuizRoundRequest extends QuizRequest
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
            'name' => ['required', 'string', 'max:120'],
        ];
    }
}
