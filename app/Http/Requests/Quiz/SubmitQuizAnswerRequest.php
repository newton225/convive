<?php

namespace App\Http\Requests\Quiz;

use Illuminate\Foundation\Http\FormRequest;

/**
 * La reponse d'un invite. Ouverte a tous : c'est le cookie d'appareil, verifie par le controleur,
 * qui dit qui joue ; l'appartenance des options a la question se verifie dans `SubmitQuizAnswer`.
 */
class SubmitQuizAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question_id' => ['required', 'integer'],
            'option_ids' => ['required', 'array', 'min:1', 'max:4'],
            'option_ids.*' => ['integer', 'distinct'],
        ];
    }
}
