<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\HostQuiz;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\Tenant;
use App\Support\ListPage;
use App\Support\Search\UnaccentedSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Les gagnants du jeu et les telephones des joueurs (spec, « Gagnants »). L'equipe verifie le billet
 * avant de remettre le lot, et libere un billet dont le telephone est perdu. Listes paginees par le
 * serveur : une salle entiere peut jouer.
 */
class QuizWinnerController extends Controller
{
    private const Tabs = ['winners', 'players'];

    public function index(Request $request, Tenant $tenant, Event $event): Response
    {
        Gate::authorize('host', [Quiz::class, $tenant]);

        $quiz = Quiz::forEvent($event);
        $tab = in_array($request->input('filter.tab'), self::Tabs, true) ? $request->input('filter.tab') : 'winners';
        $search = trim((string) $request->input('filter.search', ''));
        $matchesRegistration = fn (Builder $registration) => $registration->where(fn (Builder $any) => UnaccentedSearch::apply($any, ['name', 'reference'], $search));

        if ($tab === 'winners') {
            $query = QuizAward::query()
                ->where('quiz_id', $quiz->id)
                ->with(['round', 'player.ticket.registration.tableAssignment.seatingTable'])
                ->when($search !== '', fn (Builder $awards) => $awards->whereHas('player.ticket.registration', $matchesRegistration))
                // Manche apres manche, le classement general en dernier.
                ->orderByRaw('case when quiz_round_id is null then 1 else 0 end')
                ->orderBy('quiz_round_id')
                ->orderBy('rank');

            $page = ListPage::of($query, $request)->through(fn (QuizAward $award) => [
                'id' => $award->id,
                'roundName' => $award->round?->name,
                'rank' => $award->rank,
                'points' => $award->points,
                'winner' => $award->player === null ? null : [
                    'playerId' => $award->player->id,
                    'name' => $award->player->displayName(),
                    'reference' => $award->player->ticket?->registration->reference,
                    'tableNumber' => $award->player->tableNumber(),
                ],
                'handedOutAt' => $award->handed_out_at?->toISOString(),
            ]);
        } else {
            $query = QuizPlayer::query()
                ->where('quiz_id', $quiz->id)
                ->with('ticket.registration')
                ->when($search !== '', fn (Builder $players) => $players->whereHas('ticket.registration', $matchesRegistration))
                ->orderByDesc('joined_at')
                ->orderByDesc('id');

            $page = ListPage::of($query, $request)->through(fn (QuizPlayer $player) => [
                'id' => $player->id,
                'name' => $player->displayName(),
                'reference' => $player->ticket?->registration->reference,
                'joinedAt' => $player->joined_at->toISOString(),
                'bound' => $player->device_token_hash !== null,
                'releasedAt' => $player->released_at?->toISOString(),
            ]);
        }

        return Inertia::render('events/quiz-winners', [
            'tenant' => ['slug' => $tenant->slug],
            'event' => ['id' => $event->id, 'name' => $event->name],
            // Une seule des deux listes, celle de l'onglet choisi.
            'awards' => $tab === 'winners' ? collect($page->items())->values() : null,
            'players' => $tab === 'players' ? collect($page->items())->values() : null,
            'meta' => ListPage::meta($page),
            'filters' => ['tab' => $tab, 'search' => $search !== '' ? $search : null],
        ]);
    }

    public function markHandedOut(Request $request, Tenant $tenant, Event $event, QuizAward $award, HostQuiz $host): RedirectResponse
    {
        Gate::authorize('host', [Quiz::class, $tenant]);
        abort_unless($award->quiz->event_id === $event->id, 404);

        $host->markHandedOut($award, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.handed_out')]);

        return back();
    }

    public function release(Request $request, Tenant $tenant, Event $event, QuizPlayer $player, HostQuiz $host): RedirectResponse
    {
        Gate::authorize('host', [Quiz::class, $tenant]);
        abort_unless($player->quiz->event_id === $event->id, 404);

        $host->releasePlayer($player, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.released')]);

        return back();
    }
}
