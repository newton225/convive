<?php

namespace App\Actions\Quiz;

use App\Enums\QuizQuestionType;
use App\Events\Quiz\QuizAnswerCountChanged;
use App\Models\QuizAnswer;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * La reponse d'un joueur (spec, « Reponses et tirage, cote serveur ») : a la question ouverte,
 * recue avant la fin du temps plus deux secondes de tolerance (l'heure du serveur fait foi), avec
 * des options de cette question, une seule fois. Un rejeu rend la reponse deja enregistree.
 * Choix multiple : tout ou rien, seule la combinaison exacte est juste.
 */
class SubmitQuizAnswer
{
    /**
     * @param  array<int, int>  $optionIds
     */
    public function handle(QuizPlayer $player, QuizQuestion $question, array $optionIds): QuizAnswer
    {
        $quiz = $player->quiz()->firstOrFail();
        $existing = QuizAnswer::where('quiz_player_id', $player->id)->where('quiz_question_id', $question->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        if (! $player->isStillConfirmed()) {
            throw ValidationException::withMessages(['answer' => __('quiz.guest.refused.not_confirmed')]);
        }

        if ($quiz->current_question_id !== $question->id || ! $quiz->acceptsAnswersAt(now())) {
            throw ValidationException::withMessages(['answer' => __('quiz.guest.too_late')]);
        }

        $question->loadMissing('options');
        $selected = array_values(array_unique(array_map('intval', $optionIds)));
        $known = $question->options->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($selected === []
            || array_diff($selected, $known) !== []
            || ($question->type !== QuizQuestionType::Multiple && count($selected) !== 1)) {
            throw ValidationException::withMessages(['answer' => __('quiz.guest.invalid_answer')]);
        }

        sort($selected);

        try {
            $answer = QuizAnswer::create([
                'quiz_player_id' => $player->id,
                'quiz_question_id' => $question->id,
                'selected_option_ids' => $selected,
                'is_correct' => $question->isCorrectSelection($selected),
                'received_at' => now(),
                'response_ms' => max(0, now()->getTimestampMs() - (int) $quiz->question_opened_ms),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Double envoi au meme instant : la contrainte unique garde la premiere reponse.
            return QuizAnswer::where('quiz_player_id', $player->id)->where('quiz_question_id', $question->id)->firstOrFail();
        }

        QuizAnswerCountChanged::throttled($quiz, $question->id, QuizAnswer::where('quiz_question_id', $question->id)->count());

        return $answer;
    }
}
