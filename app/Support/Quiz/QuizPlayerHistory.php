<?php

namespace App\Support\Quiz;

use App\Enums\QuizQuestionType;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizOption;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;

/**
 * « Mes resultats » d'un joueur, une fois le jeu termine (decisions du 2026-12-08 et du 2026-12-10) : sa
 * place a chaque manche et au general, les podiums, puis ses reponses. Seules les questions dont la
 * reponse a ete affichee y figurent.
 */
final class QuizPlayerHistory
{
    /**
     * @return array{standings: array<int, array{roundName: string|null, rank: int|null, points: int}>, podiums: array<int, array<string, mixed>>, questions: array<int, array<string, mixed>>}
     */
    public static function for(Quiz $quiz, QuizPlayer $player): array
    {
        $ordered = $quiz->askedOrder();
        $answers = QuizAnswer::where('quiz_player_id', $player->id)->get()->keyBy('quiz_question_id');
        $details = QuizQuestion::with(['options', 'round'])
            ->whereKey($ordered->pluck('id')->all())
            ->whereNotNull('revealed_at')
            ->get()
            ->keyBy('id');

        $questions = [];

        foreach ($ordered->values() as $index => $row) {
            $question = $details->get($row->id);

            if ($question === null) {
                continue;
            }

            $answer = $answers->get($question->id);

            $questions[] = [
                'question' => [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'type' => $question->type->value,
                    'options' => $question->options->map(fn (QuizOption $option) => [
                        'id' => $option->id,
                        'label' => $option->label,
                        'text' => $question->type === QuizQuestionType::TrueFalse ? $option->label : $option->text,
                    ])->values()->all(),
                    'closesAt' => null,
                    'durationSeconds' => $question->duration_seconds,
                    'roundName' => $question->round->name,
                    'roundPosition' => $question->round->position,
                    'position' => $index + 1,
                    'total' => $ordered->count(),
                ],
                'chosenOptionIds' => $answer?->selected_option_ids,
                'correctOptionIds' => $question->correctOptionIds(),
                'answered' => $answer !== null,
                'correct' => $answer?->is_correct,
            ];
        }

        $rounds = QuizRanking::playedRounds($quiz);
        $standings = $rounds->map(fn (QuizRound $round) => ['roundName' => $round->name] + self::place($quiz, $player, $round->id))->all();

        if ($rounds->count() > 1) {
            $standings[] = ['roundName' => null] + self::place($quiz, $player, null);
        }

        return [
            'standings' => $standings,
            'podiums' => QuizPodiums::visible($quiz),
            'questions' => $questions,
        ];
    }

    /**
     * Get the player's rank and points in a round, or in the whole game.
     *
     * @return array{rank: int|null, points: int}
     */
    public static function place(Quiz $quiz, QuizPlayer $player, ?int $roundId): array
    {
        $standings = QuizRanking::standings($quiz, $roundId);
        $index = $standings->search(fn (array $standing) => $standing['playerId'] === $player->id);

        return $index === false
            ? ['rank' => null, 'points' => 0]
            : ['rank' => $index + 1, 'points' => $standings[$index]['points']];
    }
}
