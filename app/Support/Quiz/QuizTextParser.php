<?php

namespace App\Support\Quiz;

use App\Enums\QuizQuestionType;
use App\Models\QuizQuestion;

/**
 * Lit des questions collees au format du proprietaire du projet (spec, « Importation ») :
 *
 *     Titre de la manche
 *     1. Enonce
 *        A. Proposition
 *        B. Proposition juste*
 *     2. Enonce vrai ou faux
 *        Vrai*
 *        Faux
 *
 * Le type se deduit : Vrai et Faux donnent un vrai ou faux, plus d'une etoile un choix multiple,
 * sinon un choix unique. Une etoile ailleurs qu'en fin de proposition est signalee, jamais devinee.
 */
final class QuizTextParser
{
    private const DefaultRound = 'Manche 1';

    /**
     * @return array<int, QuizImportRow>
     */
    public function parse(string $text): array
    {
        $rows = [];
        $round = self::DefaultRound;
        $current = null;

        foreach (preg_split('/\R/u', $text) ?: [] as $index => $rawLine) {
            $line = trim(str_replace("\u{00A0}", ' ', $rawLine));

            if ($line === '') {
                continue;
            }

            if (preg_match('/^\d+\s*[.)]\s*(.+)$/u', $line, $match)) {
                $current = $this->startQuestion($rows, $round, $match[1], $index + 1);

                continue;
            }

            if ($current !== null && preg_match('/^([A-Da-d])\s*[.)]\s*(.+)$/u', $line, $match)) {
                $this->addOption($current, strtoupper($match[1]), $match[2]);

                continue;
            }

            if ($current !== null && preg_match('/^(vrai|faux)\s*(\*?)\s*$/iu', $line, $match)) {
                $this->addOption($current, ucfirst(mb_strtolower($match[1])), $match[1].$match[2]);

                continue;
            }

            if ($current !== null && $current->options === []) {
                $current->prompt = trim($current->prompt.' '.$line);

                continue;
            }

            // Une ligne libre apres les propositions d'une question ouvre une nouvelle manche.
            $round = $line;
            $current = null;
        }

        return array_map(fn (QuizImportRow $row) => $this->finish($row), $rows);
    }

    /**
     * @param  array<int, QuizImportRow>  $rows
     */
    private function startQuestion(array &$rows, string $round, string $prompt, int $line): QuizImportRow
    {
        $row = new QuizImportRow($round, trim($prompt), null, [], QuizQuestion::DefaultDuration, $line);
        $rows[] = $row;

        return $row;
    }

    private function addOption(QuizImportRow $row, string $label, string $text): void
    {
        $text = trim($text);
        $isCorrect = str_ends_with($text, '*');
        $text = rtrim($isCorrect ? mb_substr($text, 0, -1) : $text);

        if (str_contains($text, '*')) {
            $row->errors[] = 'quiz.import.errors.star_inside';
        }

        if (in_array($label, ['Vrai', 'Faux'], true)) {
            $text = $label;
        }

        $row->options[] = ['label' => $label, 'text' => $text, 'isCorrect' => $isCorrect];
    }

    private function finish(QuizImportRow $row): QuizImportRow
    {
        $labels = array_column($row->options, 'label');
        $correct = count(array_filter($row->options, fn (array $option) => $option['isCorrect']));

        $row->type = match (true) {
            $labels !== [] && array_diff($labels, ['Vrai', 'Faux']) === [] => QuizQuestionType::TrueFalse,
            $correct > 1 => QuizQuestionType::Multiple,
            default => QuizQuestionType::Single,
        };

        return $row->check();
    }
}
