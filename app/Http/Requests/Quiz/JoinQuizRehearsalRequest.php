<?php

namespace App\Http\Requests\Quiz;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Rejoindre la partie d'essai : un prenom, ou le QR d'une carte fictive. Ouverte a tous : c'est le code
 * de l'essai, verifie par le controleur, qui y donne acces.
 */
class JoinQuizRehearsalRequest extends FormRequest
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
            'name' => ['required_without:qr', 'nullable', 'string', 'max:40'],
            'qr' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => __('quiz.rehearsal.guest.name')];
    }
}
