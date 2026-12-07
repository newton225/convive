<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;

/**
 * Lecture brute d'un fichier de questions par `Excel::toArray()` : aucune ligne d'en-tete
 * interpretee par le paquet, `QuizSpreadsheetParser` lit les colonnes lui-meme pour pouvoir dire
 * laquelle manque. `ToArray` est le contrat que le paquet exige de `toArray()` ; les lignes sont
 * rendues par l'appel lui-meme, rien n'est a faire ici.
 *
 * Pour un CSV, le separateur et l'encodage viennent du fichier lui-meme (`QuizSpreadsheetParser`) :
 * Excel en francais ecrit des points-virgules en Windows-1252, Google Sheets des virgules en UTF-8.
 */
class QuizQuestionsImport implements ToArray, WithCustomCsvSettings
{
    public function __construct(
        private string $delimiter = ',',
        private string $encoding = 'UTF-8',
    ) {}

    /**
     * @param  array<array-key, mixed>  $array
     */
    public function array(array $array): void {}

    /**
     * @return array<string, mixed>
     */
    public function getCsvSettings(): array
    {
        return ['delimiter' => $this->delimiter, 'input_encoding' => $this->encoding];
    }
}
