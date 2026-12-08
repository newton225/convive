<?php

namespace App\Support\Quiz;

use App\Enums\QuizPhase;
use App\Enums\QuizQuestionType;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizOption;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;

/**
 * L'etat public de la partie, le meme pour l'ecran projete, le canal Reverb et les telephones.
 * C'est le seul endroit qui decide quand la bonne reponse devient lisible : a partir de la
 * revelation, jamais avant (spec, « Anti-objectifs »).
 */
final class QuizStatePresenter
{
    private const RevealedPhases = [QuizPhase::Revealed, QuizPhase::Drawn];

    /**
     * @return array{phase: string, serverNow: string, question: array<string, mixed>|null, correctOptionIds: array<int, int>|null, correctCount: int|null, answerCount: int, winner: array{name: string, tableNumber: int|null}|null, drawn: bool, eligibleCount: int|null, remaining: int, playerCount: int}
     */
    public static function forScreen(Quiz $quiz): array
    {
        $quiz->refresh();
        $ordered = $quiz->orderedQuestions();
        $question = $quiz->current_question_id === null
            ? null
            : QuizQuestion::with(['options', 'round', 'draw.winner.ticket.registration.tableAssignment.seatingTable'])->find($quiz->current_question_id);
        $revealed = $question !== null && in_array($quiz->phase, self::RevealedPhases, true);
        $draw = $question?->draw;

        return [
            'phase' => $quiz->phase->value,
            'serverNow' => now()->toISOString(),
            'question' => $question === null || $quiz->phase === QuizPhase::Ended ? null : [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'type' => $question->type->value,
                'options' => $question->options->map(fn (QuizOption $option) => [
                    'id' => $option->id,
                    'label' => $option->label,
                    'text' => $question->type === QuizQuestionType::TrueFalse ? $option->label : $option->text,
                ])->values()->all(),
                'closesAt' => $quiz->closes_at?->toISOString(),
                'durationSeconds' => $question->duration_seconds,
                'roundName' => $question->round->name,
                'roundPosition' => $question->round->position,
                'position' => (int) $ordered->search(fn (QuizQuestion $candidate) => $candidate->id === $question->id) + 1,
                'total' => $ordered->count(),
            ],
            'correctOptionIds' => $revealed ? $question->correctOptionIds() : null,
            'correctCount' => $revealed ? QuizAnswer::where('quiz_question_id', $question->id)->where('is_correct', true)->count() : null,
            'answerCount' => $question === null ? 0 : QuizAnswer::where('quiz_question_id', $question->id)->count(),
            'winner' => $draw?->winner === null ? null : self::winner($draw->winner),
            'drawn' => $draw !== null,
            // Une seule bonne reponse retenue : elle gagne, l'ecran et les telephones ne parlent pas de tirage.
            'eligibleCount' => $draw?->eligible_count,
            'remaining' => $ordered->whereNull('played_at')->count(),
            'playerCount' => $quiz->joinedPlayerCount(),
        ];
    }

    /**
     * Get the public state, the same for every phone.
     *
     * @return array<string, mixed>
     */
    public static function forPlayer(Quiz $quiz): array
    {
        return self::forScreen($quiz);
    }

    /**
     * Get what only this phone may know : whose ticket it plays with and what it answered to the
     * current question.
     *
     * @return array{name: string, answeredOptionIds: array<int, int>|null}
     */
    public static function playerView(Quiz $quiz, QuizPlayer $player): array
    {
        $answer = $quiz->current_question_id === null
            ? null
            : QuizAnswer::where('quiz_player_id', $player->id)->where('quiz_question_id', $quiz->current_question_id)->first();

        return [
            'name' => $player->displayName(),
            'answeredOptionIds' => $answer?->selected_option_ids,
        ];
    }

    /**
     * @return array{name: string, tableNumber: int|null}
     */
    public static function winner(QuizPlayer $player): array
    {
        return [
            'name' => $player->displayName(),
            'tableNumber' => $player->tableNumber(),
        ];
    }
}
