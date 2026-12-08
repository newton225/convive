<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Enums\QuizQuestionType;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizRehearsalCard;
use App\Models\User;
use App\Support\Quiz\QuizAudit;
use App\Support\Quiz\QuizImportRow;
use Illuminate\Support\Facades\DB;

/**
 * Prepare la partie d'essai d'un evenement (decisions du 2026-12-07 et du 2026-12-08) : un jeu a part,
 * fait des questions de demonstration de `quiz.rehearsal.demo` (par defaut) ou d'une copie des
 * questions importees, avec au choix des cartes fictives a scanner comme des billets imprimes.
 * Recommencer efface l'essai precedent : le code change, l'ancien QR ne mene plus a rien. Le vrai jeu
 * n'est jamais touche.
 */
class PrepareQuizRehearsal
{
    public function __construct(
        private ImportQuizQuestions $import,
        private CopyQuizQuestions $copy,
        private EraseQuizRehearsal $erase,
    ) {}

    /**
     * @param  string|null  $source  Quiz::SourceReal ou Quiz::SourceDemo ; nul : la demonstration
     * @param  int|null  $limit  les premieres questions importees seulement ; nul : toutes
     */
    public function handle(Event $event, User $actor, ?string $source = null, int $cards = 0, ?int $limit = null): Quiz
    {
        $real = Quiz::forEvent($event);
        // La demonstration par defaut (decision du 2026-12-08) : les vraies questions ne se devoilent que sur un choix.
        $source ??= Quiz::SourceDemo;

        $rehearsal = DB::transaction(function () use ($event, $real, $source, $cards, $limit) {
            $this->erase->delete($event);

            $rehearsal = Quiz::create([
                'event_id' => $event->id,
                'is_rehearsal' => true,
                'rehearsal_code' => bin2hex(random_bytes(32)),
                'rehearsal_source' => $source,
                'shuffle_questions' => $real->shuffle_questions,
                // Sans carte, il n'y a pas d'entree a simuler ; avec, le reglage du vrai jeu s'applique.
                'requires_arrival' => $cards > 0 && $real->requires_arrival,
            ]);

            if ($source === Quiz::SourceReal) {
                $this->copy->handle($real, $rehearsal, $limit);
            } else {
                $this->import->handle($rehearsal, $this->demoRows());
            }

            $this->createCards($rehearsal, $cards);

            return $rehearsal;
        });

        QuizAudit::record($event, $actor, AuditLogType::QuizRehearsalPrepared, [
            'count' => $rehearsal->questions()->count(),
            'source' => $source,
            'cards' => $cards,
        ]);

        return $rehearsal;
    }

    private function createCards(Quiz $rehearsal, int $count): void
    {
        /** @var array<int, string> $names */
        $names = __('quiz.rehearsal.card_names');

        for ($index = 0; $index < $count; $index++) {
            $turn = intdiv($index, count($names));

            QuizRehearsalCard::create([
                'quiz_id' => $rehearsal->id,
                'name' => $names[$index % count($names)].($turn > 0 ? ' '.($turn + 1) : ''),
                'code' => bin2hex(random_bytes(32)),
            ]);
        }
    }

    /**
     * @return array<int, QuizImportRow>
     */
    private function demoRows(): array
    {
        /** @var array<int, array{prompt: string, type: string, duration: int, options: array<int, array{text: string, correct: bool}>}> $demo */
        $demo = __('quiz.rehearsal.demo');
        $round = __('quiz.rehearsal.round');

        return array_map(fn (array $question, int $index) => new QuizImportRow(
            round: $round,
            prompt: $question['prompt'],
            type: QuizQuestionType::from($question['type']),
            options: array_map(fn (array $option, int $position) => [
                'label' => (string) ($position + 1),
                'text' => $option['text'],
                'isCorrect' => $option['correct'],
            ], $question['options'], array_keys($question['options'])),
            durationSeconds: $question['duration'],
            line: $index + 1,
        ), $demo, array_keys($demo));
    }
}
