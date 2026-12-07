<?php

namespace Tests\Unit\Quiz;

use App\Enums\QuizQuestionType;
use App\Support\Quiz\QuizImportRow;
use App\Support\Quiz\QuizTextParser;
use Tests\TestCase;

/**
 * Lecture des questions collees, au format transmis par le proprietaire du projet : ses quatre
 * series servent de reference (tests/Fixtures/quiz/series.txt).
 */
class QuizTextParserTest extends TestCase
{
    /**
     * @return array<int, QuizImportRow>
     */
    private function series(): array
    {
        return (new QuizTextParser)->parse((string) file_get_contents(base_path('tests/Fixtures/quiz/series.txt')));
    }

    /**
     * @return array<int, string>
     */
    private function correctLabels(QuizImportRow $row): array
    {
        return array_values(array_map(
            fn (array $option) => $option['label'],
            array_filter($row->options, fn (array $option) => $option['isCorrect']),
        ));
    }

    public function test_les_quatre_series_donnent_quatre_manches_de_dix_questions(): void
    {
        $rows = $this->series();

        $this->assertCount(40, $rows);
        $this->assertSame([
            'Quiz biblique – Connaissance générale',
            'Les profondeurs des Écritures',
            'Au-delà de la connaissance',
            'Les mystères et les profondeurs de la Parole',
        ], array_values(array_unique(array_map(fn (QuizImportRow $row) => $row->round, $rows))));

        foreach (array_chunk($rows, 10) as $round) {
            $this->assertCount(1, array_unique(array_map(fn (QuizImportRow $row) => $row->round, $round)));
        }
    }

    public function test_une_seule_etoile_donne_un_choix_unique(): void
    {
        $row = $this->series()[0];

        $this->assertSame(QuizQuestionType::Single, $row->type);
        $this->assertSame(['C'], $this->correctLabels($row));
        $this->assertSame('Nathan', $row->options[2]['text']);
        $this->assertSame(20, $row->durationSeconds);
        $this->assertTrue($row->isValid());
    }

    public function test_plusieurs_etoiles_donnent_un_choix_multiple(): void
    {
        $row = $this->series()[6];

        $this->assertSame(QuizQuestionType::Multiple, $row->type);
        $this->assertSame(['B', 'C', 'D'], $this->correctLabels($row));
        $this->assertSame('La persévérance', $row->options[0]['text']);
    }

    public function test_vrai_faux_est_reconnu(): void
    {
        $row = $this->series()[8];

        $this->assertSame(QuizQuestionType::TrueFalse, $row->type);
        $this->assertSame(['Vrai', 'Faux'], array_column($row->options, 'label'));
        $this->assertSame(['Faux'], $this->correctLabels($row));
    }

    public function test_une_etoile_au_milieu_d_une_option_est_signalee(): void
    {
        $rows = $this->series();
        $row = $rows[25];

        $this->assertStringStartsWith('Quelles affirmations concernant les alliances', $row->prompt);
        $this->assertContains('quiz.import.errors.star_inside', $row->errors);

        $invalid = array_filter($rows, fn (QuizImportRow $row) => ! $row->isValid());
        $this->assertCount(1, $invalid, 'Seule la question 6 de la troisieme serie porte une erreur.');
    }

    public function test_une_question_sans_bonne_reponse_est_signalee(): void
    {
        $rows = (new QuizTextParser)->parse("Manche\n1. Question ?\nA. Un\nB. Deux\n");

        $this->assertContains('quiz.import.errors.no_correct', $rows[0]->errors);
    }

    public function test_une_question_sans_titre_de_manche_va_dans_une_manche_par_defaut(): void
    {
        $rows = (new QuizTextParser)->parse("1. Question ?\nVrai\nFaux*\n");

        $this->assertSame('Manche 1', $rows[0]->round);
        $this->assertTrue($rows[0]->isValid());
    }

    public function test_un_enonce_sur_plusieurs_lignes_est_rassemble(): void
    {
        $rows = (new QuizTextParser)->parse("1. Premiere ligne\nsuite de l enonce ?\nA. Un*\nB. Deux\n");

        $this->assertSame('Premiere ligne suite de l enonce ?', $rows[0]->prompt);
    }
}
