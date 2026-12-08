<?php

namespace App\Http\Requests\Quiz;

use App\Models\Quiz;
use Illuminate\Validation\Rule;

/**
 * Preparer la partie d'essai : d'ou viennent les questions et combien de cartes fictives.
 */
class PrepareQuizRehearsalRequest extends QuizRehearsalRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'source' => ['nullable', Rule::in([Quiz::SourceReal, Quiz::SourceDemo])],
            // Les premieres questions seulement, pour un essai court. Vide : toutes.
            'questions' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'cards' => ['nullable', 'integer', 'min:0', 'max:'.Quiz::MaxRehearsalCards],
        ];
    }
}
