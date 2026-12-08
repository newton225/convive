<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\CopyQuizQuestions;
use App\Actions\Quiz\SetQuizDurations;
use App\Enums\AuditLogType;
use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\CopyQuizQuestionsRequest;
use App\Http\Requests\Quiz\UpdateQuizDurationsRequest;
use App\Http\Requests\Quiz\UpdateQuizSettingsRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Support\Quiz\QuizAudit;
use App\Support\Quiz\QuizEditorPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * L'editeur du jeu de questions d'un evenement (spec, « Ecrans du back-office »). Le jeu est cree
 * a la premiere visite : un evenement a au plus un jeu.
 */
class QuizController extends Controller
{
    /**
     * Display the rounds and questions of the event's quiz.
     */
    public function show(Request $request, Tenant $tenant, Event $event): Response
    {
        Gate::authorize('view', [Quiz::class, $tenant]);

        $quiz = Quiz::forEvent($event);

        return Inertia::render('events/quiz', [
            'tenant' => ['slug' => $tenant->slug],
            'event' => ['id' => $event->id, 'name' => $event->name],
            'permissions' => $request->user()->toTenantPermissions($tenant),
            'quiz' => QuizEditorPresenter::present($quiz),
            'rehearsal' => $this->rehearsal($tenant, $event),
            // Les evenements vers lesquels copier les questions : nom et date, rien d'autre.
            'copyTargets' => Event::query()
                ->whereKeyNot($event->id)
                ->where('status', '!=', EventStatus::Closed)
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Event $target) => [
                    'id' => $target->id,
                    'name' => $target->name,
                    'startsAt' => $target->starts_at?->toISOString(),
                ])->values()->all(),
        ]);
    }

    /**
     * Save the quiz settings.
     */
    public function settings(UpdateQuizSettingsRequest $request, Tenant $tenant, Event $event): RedirectResponse
    {
        $quiz = Quiz::forEvent($event);
        $settings = array_map(fn (mixed $value) => (bool) $value, $request->safe()->only(['requires_arrival', 'shuffle_questions']));
        $before = ['requires_arrival' => $quiz->requires_arrival, 'shuffle_questions' => $quiz->shuffle_questions];
        $changed = array_filter($settings, fn (bool $value, string $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH);

        // L'ordre ne change plus une fois la premiere question jouee.
        if (array_key_exists('shuffle_questions', $changed) && $quiz->questions()->whereNotNull('played_at')->exists()) {
            throw ValidationException::withMessages(['shuffle_questions' => __('quiz.editor.errors.shuffle_started')]);
        }

        if ($changed !== []) {
            $quiz->update($changed);
            QuizAudit::record($event, $request->user(), AuditLogType::QuizSettingsUpdated, $changed, array_intersect_key($before, $changed));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.settings_saved')]);

        return back();
    }

    /**
     * Give the same duration to every question not played yet, of the whole quiz or of the ticked ones.
     */
    public function durations(UpdateQuizDurationsRequest $request, Tenant $tenant, Event $event, SetQuizDurations $durations): RedirectResponse
    {
        $seconds = (int) $request->validated('duration_seconds');
        $ids = $request->validated('question_ids');
        $ids = is_array($ids) ? array_map('intval', $ids) : null;
        $count = $durations->handle(Quiz::forEvent($event), $seconds, $ids);

        QuizAudit::record($event, $request->user(), AuditLogType::QuizDurationsUpdated, [
            'duration_seconds' => $seconds,
            'count' => $count,
            'scope' => $ids === null ? 'all' : 'selection',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('quiz.flash.durations_saved', $count, ['count' => $count, 'seconds' => $seconds])]);

        return back();
    }

    /**
     * Copy the rounds and questions of this quiz into the quiz of another event.
     */
    public function copy(CopyQuizQuestionsRequest $request, Tenant $tenant, Event $event, CopyQuizQuestions $copy): RedirectResponse
    {
        $target = Event::query()->findOrFail((int) $request->validated('target_event_id'));
        $count = $copy->handle(Quiz::forEvent($event), Quiz::forEvent($target));

        QuizAudit::record($event, $request->user(), AuditLogType::QuizQuestionsCopied, ['count' => $count, 'to' => $target->name]);
        QuizAudit::record($target, $request->user(), AuditLogType::QuizQuestionsImported, [
            'count' => $count,
            'rounds' => Quiz::forEvent($target)->rounds()->pluck('name')->all(),
            'source' => 'copy',
            'from' => $event->name,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('quiz.flash.copied', $count, ['count' => $count, 'event' => $target->name])]);

        return back();
    }

    /**
     * The rehearsal of this event, if one was prepared : how far it went, never its questions.
     *
     * @return array{phase: string, playerCount: int, questionCount: int, source: string, cardCount: int, canHost: bool}|null
     */
    private function rehearsal(Tenant $tenant, Event $event): ?array
    {
        $rehearsal = Quiz::rehearsalOf($event);

        return $rehearsal === null ? null : [
            'phase' => $rehearsal->phase->value,
            'playerCount' => $rehearsal->players()->count(),
            'questionCount' => $rehearsal->questions()->count(),
            'source' => $rehearsal->rehearsal_source ?? Quiz::SourceDemo,
            'cardCount' => $rehearsal->rehearsalCards()->count(),
            'canHost' => Gate::allows($rehearsal->hostingAbility(), [Quiz::class, $tenant]),
        ];
    }
}
