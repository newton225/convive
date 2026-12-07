<?php

namespace Tests\Feature\Quiz;

use App\Enums\QuizQuestionType;
use App\Exports\QuizTemplateExport;
use App\Support\Quiz\QuizSpreadsheetParser;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Lecture d'un fichier Excel de questions, une ligne par question, aux colonnes du modele.
 */
class QuizSpreadsheetParserTest extends TestCase
{
    /**
     * @param  array<int, array<int, string|int>>  $rows
     */
    private function workbook(array $rows): UploadedFile
    {
        $export = new class($rows) implements FromArray
        {
            /**
             * @param  array<int, array<int, string|int>>  $rows
             */
            public function __construct(private array $rows) {}

            /**
             * @return array<int, array<int, string|int>>
             */
            public function array(): array
            {
                return $this->rows;
            }
        };

        return UploadedFile::fake()->createWithContent('questions.xlsx', (string) Excel::raw($export, ExcelFormat::XLSX));
    }

    public function test_le_modele_relu_vide_ne_donne_aucune_ligne(): void
    {
        $file = UploadedFile::fake()->createWithContent('modele.xlsx', (string) Excel::raw(new QuizTemplateExport, ExcelFormat::XLSX));

        $this->assertSame([], (new QuizSpreadsheetParser)->parse($file));
    }

    public function test_une_ligne_excel_complete_est_lue(): void
    {
        $rows = (new QuizSpreadsheetParser)->parse($this->workbook([
            QuizTemplateExport::Headings,
            ['Connaissance générale', 'Lesquelles figurent dans le fruit ?', 'choix multiple', 'La persévérance', 'La bienveillance', 'La patience', 'La douceur', 'B, C, D', 30],
            ['Connaissance générale', 'Priscille et Aquilas ont aidé Apollos.', 'Vrai ou faux', '', '', '', '', 'Vrai', ''],
        ]));

        $this->assertCount(2, $rows);
        $this->assertSame(QuizQuestionType::Multiple, $rows[0]->type);
        $this->assertSame(30, $rows[0]->durationSeconds);
        $this->assertSame([false, true, true, true], array_column($rows[0]->options, 'isCorrect'));
        $this->assertSame(2, $rows[0]->line);
        $this->assertTrue($rows[0]->isValid());

        $this->assertSame(QuizQuestionType::TrueFalse, $rows[1]->type);
        $this->assertSame([true, false], array_column($rows[1]->options, 'isCorrect'));
        $this->assertSame(20, $rows[1]->durationSeconds);
    }

    public function test_un_type_inconnu_est_signale(): void
    {
        $rows = (new QuizSpreadsheetParser)->parse($this->workbook([
            QuizTemplateExport::Headings,
            ['Manche', 'Question ?', 'devinette', 'Un', 'Deux', '', '', 'A', ''],
        ]));

        $this->assertContains('quiz.import.errors.unknown_type', $rows[0]->errors);
    }

    public function test_un_choix_unique_marque_deux_fois_est_signale(): void
    {
        $rows = (new QuizSpreadsheetParser)->parse($this->workbook([
            QuizTemplateExport::Headings,
            ['Manche', 'Question ?', 'choix unique', 'Un', 'Deux', 'Trois', '', 'B, C', ''],
        ]));

        $this->assertContains('quiz.import.errors.single_with_many', $rows[0]->errors);
    }

    public function test_une_bonne_reponse_sans_proposition_est_signalee(): void
    {
        $rows = (new QuizSpreadsheetParser)->parse($this->workbook([
            QuizTemplateExport::Headings,
            ['Manche', 'Question ?', 'choix unique', 'Un', 'Deux', '', '', 'D', ''],
        ]));

        $this->assertContains('quiz.import.errors.correct_not_an_option', $rows[0]->errors);
    }
}
