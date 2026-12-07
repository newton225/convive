<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\DrawQuizWinner;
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
        Gate::authorize('host', [Quiz::class, $tenant]);

        $quiz = $this->quiz($request, $event);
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
        ]);
    }

    public function openNext(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->openNext($this->quiz($request, $event), $request->user()));
    }

    public function close(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->close($this->quiz($request, $event), $request->user()));
    }

    public function reveal(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->reveal($this->quiz($request, $event), $request->user()));
    }

    public function draw(Request $request, Tenant $tenant, Event $event, DrawQuizWinner $draw): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $draw->handle($this->quiz($request, $event), $request->user()));
    }

    public function end(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->end($this->quiz($request, $event), $request->user()));
    }

    /**
     * Get the quiz the route plays : the rehearsal on its own routes (404 when none was prepared), the
     * real quiz otherwise.
     */
    private function quiz(Request $request, Event $event): Quiz
    {
        if (! $request->routeIs('tenants.events.quiz.rehearsal.*')) {
            return Quiz::forEvent($event);
        }

        $rehearsal = Quiz::rehearsalOf($event);
        abort_if($rehearsal === null, 404);

        return $rehearsal;
    }

    /**
     * Authorise, play the gesture, then come back to the screen with its fresh state.
     */
    private function gesture(Tenant $tenant, callable $play): RedirectResponse
    {
        Gate::authorize('host', [Quiz::class, $tenant]);

        $play();

        return back();
    }
}
