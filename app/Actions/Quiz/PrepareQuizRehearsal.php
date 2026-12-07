<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Enums\QuizQuestionType;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\User;
use App\Support\Quiz\QuizAudit;
use App\Support\Quiz\QuizImportRow;
use Illuminate\Support\Facades\DB;

/**
 * Prepare la partie d'essai d'un evenement (decision du 2026-12-07) : un jeu a part, fait des questions
 * de demonstration de `lang/{fr,en}/quiz.php` (`quiz.rehearsal.demo`), jamais des vraies. Recommencer
 * efface l'essai precedent, ses joueurs et ses tirages : le code change, l'ancien QR ne mene plus a rien.
 * Le vrai jeu n'est jamais touche.
 */
class PrepareQuizRehearsal
{
    public function __construct(
        private ImportQuizQuestions $import,
        private EraseQuizRehearsal $erase,
    ) {}

    public function handle(Event $event, User $actor): Quiz
    {
        $rehearsal = DB::transaction(function () use ($event) {
            $this->erase->delete($event);

            $rehearsal = Quiz::create([
                'event_id' => $event->id,
                'is_rehearsal' => true,
                'rehearsal_code' => bin2hex(random_bytes(32)),
                // Un essai se joue avant l'evenement, personne n'est encore entre.
                'requires_arrival' => false,
            ]);

            $this->import->handle($rehearsal, $this->demoRows());

            return $rehearsal;
        });

        QuizAudit::record($event, $actor, AuditLogType::QuizRehearsalPrepared, [
            'count' => $rehearsal->questions()->count(),
        ]);

        return $rehearsal;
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
