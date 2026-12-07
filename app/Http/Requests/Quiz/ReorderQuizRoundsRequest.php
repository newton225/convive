<?php

namespace App\Http\Requests\Quiz;

/**
 * Le nouvel ordre des manches : la liste de leurs identifiants.
 */
class ReorderQuizRoundsRequest extends QuizRequest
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
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }
}
