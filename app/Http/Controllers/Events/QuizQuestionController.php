<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\SaveQuizQuestion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\SaveQuizQuestionRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Les questions d'une manche.
 */
class QuizQuestionController extends Controller
{
    public function store(SaveQuizQuestionRequest $request, Tenant $tenant, Event $event, QuizRound $round, SaveQuizQuestion $save): RedirectResponse
    {
        QuizRoundController::ensureBelongsToEvent($round, $event);

        $save->handle($round, $request->question());

        return $this->done('quiz.flash.question_created');
    }

    public function update(SaveQuizQuestionRequest $request, Tenant $tenant, Event $event, QuizQuestion $question, SaveQuizQuestion $save): RedirectResponse
    {
        self::ensureBelongsToEvent($question, $event);

        $save->handle($question->round, $request->question(), $question);

        return $this->done('quiz.flash.question_saved');
    }

    public function destroy(Tenant $tenant, Event $event, QuizQuestion $question): RedirectResponse
    {
        Gate::authorize('manage', [Quiz::class, $tenant]);
        self::ensureBelongsToEvent($question, $event);

        if ($question->isPlayed()) {
            throw ValidationException::withMessages(['question' => __('quiz.editor.errors.played')]);
        }

        $question->delete();

        return $this->done('quiz.flash.question_deleted');
    }

    /**
     * Abort with 404 when the question is not part of the event's quiz.
     */
    public static function ensureBelongsToEvent(QuizQuestion $question, Event $event): void
    {
        abort_unless($question->round->quiz->event_id === $event->id, 404);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return back();
    }
}
