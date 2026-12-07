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

    public function test_un_csv_d_excel_en_francais_point_virgule_et_accents_windows_est_lu(): void
    {
        $csv = "Manche;Question;Type;A;B;C;D;Bonnes réponses;Durée (s)\r\n"
            ."Connaissance générale;Qui était juge sous un palmier ?;choix unique;Jaël;Débora;Mical;Anne;B;25\r\n"
            ."Connaissance générale;Lesquelles figurent dans le fruit ?;choix multiple;La jalousie;La bienveillance;La patience;La douceur;B, C, D;\r\n";
        $file = UploadedFile::fake()->createWithContent('questions.csv', (string) mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));

        $rows = (new QuizSpreadsheetParser)->parse($file);

        $this->assertCount(2, $rows);
        $this->assertSame('Connaissance générale', $rows[0]->round);
        $this->assertSame(['Jaël', 'Débora', 'Mical', 'Anne'], array_column($rows[0]->options, 'text'));
        $this->assertSame([false, true, false, false], array_column($rows[0]->options, 'isCorrect'));
        $this->assertSame(25, $rows[0]->durationSeconds);
        $this->assertSame([false, true, true, true], array_column($rows[1]->options, 'isCorrect'));
        $this->assertTrue($rows[0]->isValid());
        $this->assertTrue($rows[1]->isValid());
    }

    public function test_un_csv_de_google_sheets_a_virgules_en_utf8_est_lu(): void
    {
        $csv = "\u{FEFF}Manche,Question,Type,A,B,C,D,Bonnes reponses,Duree (s)\n"
            ."Connaissance générale,\"Qui, parmi eux, fut choisi ?\",choix multiple,Philippe,Nicanor,Barnabas,Nicolas,\"A, B, D\",20\n"
            ."Connaissance générale,Priscille et Aquilas ont aidé Apollos.,vrai ou faux,,,,,Vrai,\n";
        $file = UploadedFile::fake()->createWithContent('questions.csv', $csv);

        $rows = (new QuizSpreadsheetParser)->parse($file);

        $this->assertCount(2, $rows);
        $this->assertSame('Qui, parmi eux, fut choisi ?', $rows[0]->prompt);
        $this->assertSame([true, true, false, true], array_column($rows[0]->options, 'isCorrect'));
        $this->assertSame([true, false], array_column($rows[1]->options, 'isCorrect'));
        $this->assertTrue($rows[0]->isValid());
        $this->assertTrue($rows[1]->isValid());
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
