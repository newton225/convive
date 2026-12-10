<?php

namespace App\Actions\Quiz;

use App\Enums\AuditLogType;
use App\Enums\QuizPhase;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Support\Quiz\QuizAudit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Efface tout ce qui a ete joue (joueurs, reponses, podiums, lots remis) et rend les questions non
 * jouees. Les manches, les questions, leurs durees et le journal d'audit restent. Sous le meme verrou que
 * les gestes de l'animateur.
 */
class ResetQuiz
{
    /**
     * @return array{players: int, answers: int, awards: int}
     */
    public function counts(Quiz $quiz): array
    {
        $questionIds = $quiz->orderedQuestions()->pluck('id')->all();

        return [
            'players' => $quiz->players()->count(),
            'answers' => QuizAnswer::whereIn('quiz_question_id', $questionIds)->count(),
            'awards' => QuizAward::where('quiz_id', $quiz->id)->count(),
        ];
    }

    public function handle(Quiz $quiz): void
    {
        Cache::lock("quiz-host:{$quiz->channelName()}", 10)->block(5, function () use ($quiz) {
            $counts = $this->counts($quiz);

            DB::transaction(function () use ($quiz) {
                $questionIds = $quiz->orderedQuestions()->pluck('id')->all();

                QuizAward::where('quiz_id', $quiz->id)->delete();
                // La table de l'ancien tirage, encore presente : rien ne doit y rester.
                DB::table('quiz_draws')->whereIn('quiz_question_id', $questionIds)->delete();
                QuizAnswer::whereIn('quiz_question_id', $questionIds)->delete();
                QuizPlayer::where('quiz_id', $quiz->id)->delete();
                QuizQuestion::whereKey($questionIds)->update(['played_at' => null, 'revealed_at' => null]);

                $quiz->update([
                    'phase' => QuizPhase::Idle,
                    'current_question_id' => null,
                    'opened_at' => null,
                    'question_opened_ms' => null,
                    'closes_at' => null,
                    'started_at' => null,
                    'ended_at' => null,
                ]);
            });

            // Sans acteur : le geste vient du serveur, pas d'un membre connecte.
            QuizAudit::record($quiz->event, null, AuditLogType::QuizReset, $counts);
        });

        // Un ecran reste ouvert revient a l'attente ; Reverb injoignable n'annule pas la remise a zero.
        rescue(fn () => QuizStateChanged::dispatch($quiz->refresh()));
    }
}
