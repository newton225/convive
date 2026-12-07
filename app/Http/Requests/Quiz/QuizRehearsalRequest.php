<?php

namespace App\Http\Requests\Quiz;

/**
 * Preparer ou effacer la partie d'essai : c'est preparer le jeu, `quiz.manage`.
 */
class QuizRehearsalRequest extends QuizRequest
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
        return [];
    }
}
