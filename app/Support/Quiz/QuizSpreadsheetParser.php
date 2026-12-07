<?php

namespace App\Support\Quiz;

use App\Enums\QuizQuestionType;
use App\Imports\QuizQuestionsImport;
use App\Models\QuizQuestion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Lit un fichier Excel de questions, une ligne par question, aux colonnes du modele
 * (`QuizTemplateExport::Headings`). Les en-tetes et les types se comparent sans accents ni casse :
 * « Bonnes réponses » vaut « bonnes reponses ».
 */
final class QuizSpreadsheetParser
{
    private const Letters = ['A', 'B', 'C', 'D'];

    /**
     * @return array<int, QuizImportRow>
     */
    public function parse(UploadedFile $file): array
    {
        $sheet = $this->isCsv($file)
            ? Excel::toArray($this->csvImport($file), $file, null, ExcelFormat::CSV)[0] ?? []
            : Excel::toArray(new QuizQuestionsImport, $file)[0] ?? [];
        $headings = array_map(fn ($cell) => $this->normalize((string) $cell), array_shift($sheet) ?? []);
        $columns = array_flip($headings);

        $rows = [];

        foreach ($sheet as $index => $cells) {
            $value = fn (string $heading): string => trim((string) ($cells[$columns[$heading] ?? -1] ?? ''));

            if (implode('', array_map(fn ($cell) => trim((string) $cell), $cells)) === '') {
                continue;
            }

            $type = $this->type($value('type'));
            $duration = $value('duree (s)');

            $row = new QuizImportRow(
                round: $value('manche') !== '' ? $value('manche') : 'Manche 1',
                prompt: $value('question'),
                type: $type,
                options: [],
                durationSeconds: $duration === '' ? QuizQuestion::DefaultDuration : (is_numeric($duration) ? (int) $duration : 0),
                line: $index + 2,
            );

            $correct = $this->correctAnswers($value('bonnes reponses'));

            if ($type === QuizQuestionType::TrueFalse) {
                foreach (['Vrai', 'Faux'] as $label) {
                    $row->options[] = ['label' => $label, 'text' => $label, 'isCorrect' => in_array(mb_strtoupper($label), $correct, true)];
                }
            } else {
                foreach (self::Letters as $letter) {
                    if ($value(mb_strtolower($letter)) !== '') {
                        $row->options[] = ['label' => $letter, 'text' => $value(mb_strtolower($letter)), 'isCorrect' => in_array($letter, $correct, true)];
                    }
                }
            }

            $known = array_map(fn (array $option) => mb_strtoupper($option['label']), $row->options);

            if (array_diff($correct, $known) !== []) {
                $row->errors[] = 'quiz.import.errors.correct_not_an_option';
            }

            $rows[] = $row->check();
        }

        return $rows;
    }

    private function isCsv(UploadedFile $file): bool
    {
        return strtolower($file->getClientOriginalExtension()) === 'csv';
    }

    /**
     * Le separateur se lit sur la ligne d'en-tete, la plus frequente des trois l'emporte : la colonne
     * « Bonnes reponses » contient elle-meme des virgules, un separateur impose casserait l'un des deux
     * formats. Un fichier qui n'est pas de l'UTF-8 valide vient d'Excel sous Windows (Windows-1252).
     */
    private function csvImport(UploadedFile $file): QuizQuestionsImport
    {
        $content = (string) file_get_contents($file->getRealPath());
        $header = strtok($content, "\r\n") ?: '';
        $counts = [';' => substr_count($header, ';'), ',' => substr_count($header, ','), "\t" => substr_count($header, "\t")];
        arsort($counts);

        return new QuizQuestionsImport(
            delimiter: (string) array_key_first($counts),
            encoding: mb_check_encoding($content, 'UTF-8') ? 'UTF-8' : 'Windows-1252',
        );
    }

    private function type(string $value): ?QuizQuestionType
    {
        return match ($this->normalize($value)) {
            'choix unique', 'unique' => QuizQuestionType::Single,
            'choix multiple', 'multiple' => QuizQuestionType::Multiple,
            'vrai ou faux', 'vrai/faux', 'vrai faux' => QuizQuestionType::TrueFalse,
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function correctAnswers(string $value): array
    {
        $parts = preg_split('/[\s,;\/]+/u', mb_strtoupper(Str::ascii($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($parts));
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(Str::ascii($value))) ?? '');
    }
}
