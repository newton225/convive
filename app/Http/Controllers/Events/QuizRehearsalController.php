<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\EraseQuizRehearsal;
use App\Actions\Quiz\PrepareQuizRehearsal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\PrepareQuizRehearsalRequest;
use App\Http\Requests\Quiz\QuizRehearsalRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizRehearsalCard;
use App\Models\Tenant;
use App\Support\TicketQrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Preparer et effacer la partie d'essai d'un evenement (decision du 2026-12-07). L'animation de
 * l'essai passe par `QuizHostController`, sur les routes `tenants.events.quiz.rehearsal.*`.
 */
class QuizRehearsalController extends Controller
{
    public function store(PrepareQuizRehearsalRequest $request, Tenant $tenant, Event $event, PrepareQuizRehearsal $prepare): RedirectResponse
    {
        $source = $request->validated('source');

        $limit = $request->validated('questions');

        $prepare->handle(
            $event,
            $request->user(),
            $source === null ? null : (string) $source,
            (int) $request->validated('cards'),
            $limit === null ? null : (int) $limit,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.rehearsal_prepared')]);

        return back();
    }

    public function destroy(QuizRehearsalRequest $request, Tenant $tenant, Event $event, EraseQuizRehearsal $erase): RedirectResponse
    {
        $erase->handle($event, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.rehearsal_erased')]);

        return back();
    }

    /**
     * The fictitious cards, to be scanned on screen or printed, with the simulated entry.
     */
    public function cards(Tenant $tenant, Event $event): Response
    {
        Gate::authorize('manage', [Quiz::class, $tenant]);

        $rehearsal = Quiz::rehearsalOf($event);
        abort_if($rehearsal === null, 404);

        $base = $event->publicUrl() === null ? null : $event->publicUrl().'/quiz/trial/'.$rehearsal->rehearsal_code;

        return Inertia::render('events/quiz-rehearsal-cards', [
            'tenant' => ['slug' => $tenant->slug],
            'event' => ['id' => $event->id, 'name' => $event->name],
            'requiresArrival' => $rehearsal->requires_arrival,
            'cards' => $rehearsal->rehearsalCards()->orderBy('id')->get()->map(fn (QuizRehearsalCard $card) => [
                'id' => $card->id,
                'name' => $card->name,
                'qr' => TicketQrCode::dataUri($card->code),
                'entered' => $card->entered_at !== null,
                'ticketUrl' => $base === null ? null : $base.'/ticket/'.$card->code,
            ])->all(),
        ]);
    }

    /**
     * Simulate the scan at the door for one card. Rien n'entre au journal des passages de l'evenement.
     */
    public function enter(QuizRehearsalRequest $request, Tenant $tenant, Event $event, int $card): RedirectResponse
    {
        $found = Quiz::rehearsalOf($event)?->rehearsalCards()->whereKey($card)->first();
        abort_if($found === null, 404);

        $found->update(['entered_at' => $found->entered_at ?? now()]);

        return back();
    }
}
