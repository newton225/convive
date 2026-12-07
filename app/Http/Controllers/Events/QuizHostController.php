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

        $quiz = Quiz::forEvent($event);
        $joinUrl = $event->publicUrl() === null ? null : $event->publicUrl().'/quiz';
        $branding = $tenant->brandingOrCreate();

        return Inertia::render('events/quiz-host', [
            'tenant' => ['slug' => $tenant->slug, 'displayName' => $branding->display_name ?? $tenant->name],
            'event' => ['id' => $event->id, 'name' => $event->name, 'colors' => $event->colors()],
            'logoUrl' => $branding->brandFileUrl(BrandFile::Logo),
            'channel' => ['name' => $quiz->channelName()],
            'state' => QuizStatePresenter::forScreen($quiz),
            'joinUrl' => $joinUrl,
            'joinQr' => $joinUrl === null ? null : TicketQrCode::dataUri($joinUrl),
        ]);
    }

    public function openNext(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->openNext(Quiz::forEvent($event), $request->user()));
    }

    public function close(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->close(Quiz::forEvent($event), $request->user()));
    }

    public function reveal(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->reveal(Quiz::forEvent($event), $request->user()));
    }

    public function draw(Request $request, Tenant $tenant, Event $event, DrawQuizWinner $draw): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $draw->handle(Quiz::forEvent($event), $request->user()));
    }

    public function end(Request $request, Tenant $tenant, Event $event, HostQuiz $host): RedirectResponse
    {
        return $this->gesture($tenant, fn () => $host->end(Quiz::forEvent($event), $request->user()));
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
