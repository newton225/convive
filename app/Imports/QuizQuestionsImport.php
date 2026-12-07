<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

/**
 * Lecture brute d'un fichier de questions par `Excel::toArray()` : aucune ligne d'en-tete
 * interpretee par le paquet, `QuizSpreadsheetParser` lit les colonnes lui-meme pour pouvoir dire
 * laquelle manque. `ToArray` est le contrat que le paquet exige de `toArray()` ; les lignes sont
 * rendues par l'appel lui-meme, rien n'est a faire ici.
 */
class QuizQuestionsImport implements ToArray
{
    /**
     * @param  array<array-key, mixed>  $array
     */
    public function array(array $array): void {}
}
