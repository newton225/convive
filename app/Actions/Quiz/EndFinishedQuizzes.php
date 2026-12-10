<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Enums\QuizPhase;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Quiz;
use App\Support\Quiz\QuizAudit;
use App\Support\Quiz\QuizRanking;
use Illuminate\Support\Facades\Cache;

/**
 * Termine les jeux finis que personne n'a clos (decision du 2026-12-08) : toutes les questions jouees,
 * leurs reponses affichees, et plus rien depuis 30 minutes. Sans cela, un animateur qui ferme son
 * navigateur priverait les invites de leurs resultats. Un jeu auquel il reste des questions ne se termine
 * jamais seul. A appeler dans le contexte d'une organisation.
 */
class EndFinishedQuizzes
{
    public const IdleMinutes = 30;

    private const FinishedPhases = [QuizPhase::Revealed, QuizPhase::Podium, QuizPhase::Ranking];

    public function handle(): void
    {
        Quiz::query()
            ->whereIn('phase', self::FinishedPhases)
            ->where('updated_at', '<', now()->subMinutes(self::IdleMinutes))
            ->whereDoesntHave('questions', fn ($questions) => $questions->whereNull('played_at'))
            ->get()
            ->each(fn (Quiz $quiz) => $this->end($quiz));
    }

    private function end(Quiz $quiz): void
    {
        // Le meme verrou que les gestes de l'animateur : il peut cliquer au meme instant.
        $ended = Cache::lock("quiz-host:{$quiz->channelName()}", 10)->block(5, function () use ($quiz) {
            if (! in_array($quiz->refresh()->phase, self::FinishedPhases, true)) {
                return false;
            }

            QuizRanking::awardAll($quiz);
            $quiz->update(['phase' => QuizPhase::Ended, 'ended_at' => now()]);
            // Sans acteur : c'est l'application qui termine.
            QuizAudit::record($quiz->event, null, AuditLogType::QuizEnded, ['automatic' => true]);

            return true;
        });

        if ($ended) {
            rescue(fn () => QuizStateChanged::dispatch($quiz->refresh()));
        }
    }
}
