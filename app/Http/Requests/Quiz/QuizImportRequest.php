<?php

namespace App\Http\Requests\Quiz;

/**
 * Un import de questions : un texte colle ou un fichier Excel, l'un ou l'autre. L'apercu et la
 * confirmation envoient la meme source, relue chaque fois au serveur : on ne fait jamais confiance
 * a des lignes renvoyees par le navigateur.
 */
class QuizImportRequest extends QuizRequest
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
            'text' => ['required_without:file', 'nullable', 'string', 'max:100000'],
            'file' => ['required_without:text', 'nullable', 'file', 'mimes:xlsx', 'max:2048'],
        ];
    }
}
