<?php

namespace App\Http\Controllers\Events;

use App\Enums\EventStatus;
use App\Enums\QuizPhase;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le mode jeu (decision du 2026-12-07) : l'animateur projette son ecran avant de lancer la partie, et le
 * tableau de bord ou la liste des evenements montreraient a la salle montants, inscrits et preuves. Cette
 * page, sans menu, ne donne que ce qu'il faut pour choisir le jeu : nom, date, nombre de questions. Son
 * adresse se garde en favori : ouverte avant connexion, elle y ramene apres.
 */
class QuizModeController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        Gate::authorize('host', [Quiz::class, $tenant]);

        $events = Event::query()
            ->published()
            ->where('status', '!=', EventStatus::Closed)
            ->whereHas('quiz', fn ($quiz) => $quiz
                ->where('phase', '!=', QuizPhase::Ended)
                ->whereHas('questions'))
            ->with('quiz')
            ->orderBy('starts_at')
            ->get();

        return Inertia::render('quiz-mode', [
            'tenant' => ['slug' => $tenant->slug, 'displayName' => $tenant->brandingOrCreate()->display_name ?? $tenant->name],
            'games' => $events->map(fn (Event $event) => [
                'eventId' => $event->id,
                'name' => $event->name,
                'startsAt' => $event->starts_at?->toISOString(),
                'questionCount' => $event->quiz?->questions()->count() ?? 0,
                'started' => $event->quiz?->started_at !== null,
            ])->values()->all(),
        ]);
    }
}
