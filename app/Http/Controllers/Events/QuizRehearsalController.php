<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\EraseQuizRehearsal;
use App\Actions\Quiz\PrepareQuizRehearsal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\QuizRehearsalRequest;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Preparer et effacer la partie d'essai d'un evenement (decision du 2026-12-07). L'animation de
 * l'essai passe par `QuizHostController`, sur les routes `tenants.events.quiz.rehearsal.*`.
 */
class QuizRehearsalController extends Controller
{
    public function store(QuizRehearsalRequest $request, Tenant $tenant, Event $event, PrepareQuizRehearsal $prepare): RedirectResponse
    {
        $prepare->handle($event, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.rehearsal_prepared')]);

        return back();
    }

    public function destroy(QuizRehearsalRequest $request, Tenant $tenant, Event $event, EraseQuizRehearsal $erase): RedirectResponse
    {
        $erase->handle($event, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.rehearsal_erased')]);

        return back();
    }
}
