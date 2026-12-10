<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\HostQuiz;
use App\Enums\BrandFile;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Support\Quiz\QuizStatePresenter;
use App\Support\TicketQrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * L'ecran projete et les gestes de l'animateur (spec, « Animation »). Aux couleurs de
 * l'organisation : c'est ce que voit la salle, exception assumee au back-office neutre.
 *
 * Les memes ecran et gestes servent la partie d'essai, sur les routes `tenants.events.quiz.rehearsal.*`
 * (decision du 2026-12-07) : le nom de la route dit quel jeu est anime, jamais un champ envoye.
 */
class QuizHostController extends Controller
{
    /**
     * Display the projected screen. Recharge en pleine partie, il reprend la phase et la question
     * courantes depuis le serveur.
     */
    public function show(Request $request, Tenant $tenant, Event $event): Response
    {
        $quiz = $this->authorizedQuiz($request, $tenant, $event);
        $joinUrl = $event->publicUrl() === null ? null : $event->publicUrl().'/quiz';

        if ($quiz->is_rehearsal && $joinUrl !== null) {
            $joinUrl .= '/trial/'.$quiz->rehearsal_code;
        }
        $branding = $tenant->brandingOrCreate();

        return Inertia::render('events/quiz-host', [
            'tenant' => ['slug' => $tenant->slug, 'displayName' => $branding->display_name ?? $tenant->name],
            'event' => ['id' => $event->id, 'name' => $event->name, 'colors' => $event->colors()],
            'logoUrl' => $branding->brandFileUrl(BrandFile::Logo),
            'channel' => ['name' => $quiz->channelName()],
            'state' => QuizStatePresenter::forScreen($quiz),
            'joinUrl' => $joinUrl,
            'joinQr' => $joinUrl === null ? null : TicketQrCode::dataUri($joinUrl),
            'rehearsal' => $quiz->is_rehearsal,
            // Le bandeau dit si l'essai joue les vraies questions ou la demonstration.
            'rehearsalSource' => $quiz->rehearsal_source,
            'canOpenGameMode' => Gate::allows('host', [Quiz::class, $tenant]),
        ]);
    }

    public function openNext(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($request, $tenant, $event, fn (Quiz $quiz) => $host->openNext($quiz, $request->user()));
    }

    public function close(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($request, $tenant, $event, fn (Quiz $quiz) => $host->close($quiz, $request->user()));
    }

    public function reveal(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($request, $tenant, $event, fn (Quiz $quiz) => $host->reveal($quiz, $request->user()));
    }

    public function podium(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($request, $tenant, $event, fn (Quiz $quiz) => $host->showPodium($quiz, $request->user()));
    }

    public function ranking(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($request, $tenant, $event, fn (Quiz $quiz) => $host->showRanking($quiz, $request->user()));
    }

    public function end(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($request, $tenant, $event, fn (Quiz $quiz) => $host->end($quiz, $request->user()));
    }

    /**
     * Get the quiz the route plays once the member may host it : the rehearsal on its own routes (404
     * when none was prepared), the real quiz otherwise.
     */
    private function authorizedQuiz(Request $request, Tenant $tenant, Event $event): Quiz
    {
        if (! $request->routeIs('tenants.events.quiz.rehearsal.*')) {
            Gate::authorize('host', [Quiz::class, $tenant]);

            return Quiz::forEvent($event);
        }

        // Sans aucun droit sur le jeu, le refus vient avant de dire si un essai existe.
        abort_unless(Gate::any(['host', 'manage'], [Quiz::class, $tenant]), 403);

        $rehearsal = Quiz::rehearsalOf($event);
        abort_if($rehearsal === null, 404);

        Gate::authorize($rehearsal->hostingAbility(), [Quiz::class, $tenant]);

        return $rehearsal;
    }

    /**
     * Authorise, play the gesture, then come back to the screen with its fresh state.
     *
     * @param  callable(Quiz): mixed  $play
     */
    private function gesture(Request $request, Tenant $tenant, Event $event, callable $play): RedirectResponse
    {
        $play($this->authorizedQuiz($request, $tenant, $event));

        return back();
    }
}
