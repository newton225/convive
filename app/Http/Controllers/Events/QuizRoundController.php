<?php

namespace App\Http\Controllers\Events;

use App\Enums\AuditLogType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\ReorderQuizRoundsRequest;
use App\Http\Requests\Quiz\SaveQuizRoundRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Support\Quiz\QuizAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Les manches du jeu. Une manche d'un autre evenement que celui de l'adresse recoit 404 : c'est ce
 * qui tient la limite d'un acces du support a un evenement.
 */
class QuizRoundController extends Controller
{
    public function store(SaveQuizRoundRequest $request, Tenant $tenant, Event $event): RedirectResponse
    {
        $quiz = Quiz::forEvent($event);

        $round = QuizRound::create([
            'quiz_id' => $quiz->id,
            'name' => trim((string) $request->validated('name')),
            'position' => (int) $quiz->rounds()->max('position') + 1,
        ]);

        QuizAudit::record($event, $request->user(), AuditLogType::QuizRoundCreated, ['name' => $round->name]);

        return $this->done('quiz.flash.round_created');
    }

    public function update(SaveQuizRoundRequest $request, Tenant $tenant, Event $event, QuizRound $round): RedirectResponse
    {
        self::ensureBelongsToEvent($round, $event);

        $before = $round->name;
        $round->update(['name' => trim((string) $request->validated('name'))]);

        if ($round->name !== $before) {
            QuizAudit::record($event, $request->user(), AuditLogType::QuizRoundRenamed, ['name' => $round->name], ['name' => $before]);
        }

        return $this->done('quiz.flash.round_saved');
    }

    public function destroy(Request $request, Tenant $tenant, Event $event, QuizRound $round): RedirectResponse
    {
        Gate::authorize('manage', [Quiz::class, $tenant]);
        self::ensureBelongsToEvent($round, $event);

        if ($round->hasPlayedQuestions()) {
            throw ValidationException::withMessages(['round' => __('quiz.editor.errors.round_played')]);
        }

        $questions = $round->questions()->count();
        $round->delete();

        QuizAudit::record($event, $request->user(), AuditLogType::QuizRoundDeleted, [], ['name' => $round->name, 'questions' => $questions]);

        return $this->done('quiz.flash.round_deleted');
    }

    public function reorder(ReorderQuizRoundsRequest $request, Tenant $tenant, Event $event): RedirectResponse
    {
        $quiz = Quiz::forEvent($event);
        $ids = array_map('intval', (array) $request->validated('ids'));
        $known = $quiz->rounds()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $sorted = $ids;
        sort($sorted);

        if ($sorted !== $known) {
            throw ValidationException::withMessages(['ids' => __('quiz.editor.errors.reorder')]);
        }

        $before = $quiz->rounds()->pluck('name')->all();

        DB::transaction(function () use ($ids) {
            foreach ($ids as $position => $id) {
                QuizRound::whereKey($id)->update(['position' => $position + 1]);
            }
        });

        QuizAudit::record($event, $request->user(), AuditLogType::QuizRoundsReordered, ['rounds' => $quiz->rounds()->pluck('name')->all()], ['rounds' => $before]);

        return $this->done('quiz.flash.rounds_reordered');
    }

    /**
     * Abort with 404 when the round is not part of the event's quiz.
     */
    public static function ensureBelongsToEvent(QuizRound $round, Event $event): void
    {
        abort_unless($round->quiz->event_id === $event->id, 404);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return back();
    }
}
