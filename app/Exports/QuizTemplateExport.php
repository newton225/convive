<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Le modele vide a remplir pour importer des questions (spec, « Importation »). Les en-tetes sont
 * ceux que `QuizSpreadsheetParser` attend.
 */
class QuizTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public const Headings = ['Manche', 'Question', 'Type', 'A', 'B', 'C', 'D', 'Bonnes reponses', 'Duree (s)'];

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return self::Headings;
    }
}
