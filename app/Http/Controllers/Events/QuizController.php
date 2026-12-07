<?php

namespace App\Http\Controllers\Events;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\UpdateQuizSettingsRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Support\Quiz\QuizEditorPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        ]);
    }

    /**
     * Save the quiz settings.
     */
    public function settings(UpdateQuizSettingsRequest $request, Tenant $tenant, Event $event): RedirectResponse
    {
        Quiz::forEvent($event)->update(['requires_arrival' => $request->boolean('requires_arrival')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.settings_saved')]);

        return back();
    }
}
