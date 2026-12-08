<?php

namespace App\Http\Controllers\Public;

use App\Actions\Quiz\JoinQuiz;
use App\Actions\Quiz\JoinQuizRehearsal;
use App\Actions\Quiz\SubmitQuizAnswer;
use App\Enums\BrandFile;
use App\Enums\QuizPhase;
use App\Enums\RegistrationStatus;
use App\Exceptions\QuizJoinRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\JoinQuizRehearsalRequest;
use App\Http\Requests\Quiz\SubmitQuizAnswerRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizDraw;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Support\Quiz\QuizDeviceCookie;
use App\Support\Quiz\QuizPlayerHistory;
use App\Support\Quiz\QuizStatePresenter;
use App\Support\TicketResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le jeu de questions sur le telephone de l'invite (spec, « Cote invite »). Parametres lus sur la
 * route : sur ce groupe a domaine, l'injection se fait par position (CLAUDE.md, « Lien public de
 * l'evenement »). Un evenement inconnu, non publie ou sans jeu recoit le meme 404.
 *
 * La reprise apres une coupure relit cette meme page (rechargement partiel de `state`, `player`
 * et `result`) : pas de second point d'entree en JSON.
 *
 * La partie d'essai (decision du 2026-12-07) passe par les memes pages, sous `/quiz/trial/{code}` :
 * le code de l'essai remplace le billet, et on la rejoint avec un prenom.
 */
class QuizController extends Controller
{
    public function show(Request $request): Response
    {
        [$tenant, $event, $quiz] = $this->resolve($request);
        $player = QuizDeviceCookie::player($request, $quiz);
        $branding = $tenant->brandingOrCreate();

        return Inertia::render('public/quiz', [
            'event' => ['name' => $event->name, 'colors' => $event->colors()],
            'tenant' => ['displayName' => $branding->display_name ?? $tenant->name, 'logoUrl' => $branding->brandFileUrl(BrandFile::Logo)],
            'token' => $event->public_token,
            'channel' => ['name' => $quiz->channelName()],
            'state' => fn () => QuizStatePresenter::forPlayer($quiz),
            'player' => fn () => $player === null ? null : QuizStatePresenter::playerView($quiz, $player),
            'result' => fn () => $player === null ? null : $this->result($quiz->refresh(), $player),
            'linkedTicket' => $player === null && ! $quiz->is_rehearsal ? $this->linkedTicket($request, $event) : null,
            'rehearsal' => $quiz->is_rehearsal
                ? ['code' => (string) $quiz->rehearsal_code, 'usesCards' => $quiz->rehearsalCards()->exists()]
                : null,
            'refusal' => $request->session()->get('quizRefusal'),
            // La carte d'essai venue de son billet en ligne, proposee en un toucher comme un vrai billet.
            'linkedCard' => $player === null && $quiz->is_rehearsal ? $this->linkedCard($request, $quiz) : null,
            // « Mes resultats », seulement une fois le jeu termine.
            'history' => fn () => $this->history($request, $event, $quiz->refresh(), $player),
        ]);
    }

    /**
     * Bind this phone to a ticket : the signed link of the ticket page, or the QR code of a printed
     * ticket scanned by the phone.
     */
    public function join(Request $request, JoinQuiz $join): RedirectResponse
    {
        [, $event, $quiz] = $this->resolve($request);

        $ticket = $request->filled('qr')
            ? TicketResolver::fromToken($event, (string) $request->input('qr'))
            : $this->signedTicket($event, $request->input('ticket'), $request->input('signature'));

        if ($ticket === null) {
            if ($request->filled('qr')) {
                return back()->with('quizRefusal', 'invalid_ticket');
            }

            abort(404);
        }

        try {
            $token = $join->handle($quiz, $ticket, QuizDeviceCookie::player($request, $quiz));
        } catch (QuizJoinRefused $refused) {
            return back()->with('quizRefusal', $refused->reason);
        }

        return redirect()->to(QuizDeviceCookie::path($event))->withCookie(QuizDeviceCookie::make($event, $token));
    }

    /**
     * The fictitious ticket of a rehearsal card, as received on WhatsApp.
     */
    public function trialTicket(Request $request): Response
    {
        [$tenant, $event, $quiz] = $this->resolve($request);
        $card = $quiz->rehearsalCards()->where('code', (string) $request->route('card'))->first();
        abort_if($card === null, 404);

        $branding = $tenant->brandingOrCreate();

        return Inertia::render('public/quiz-trial-ticket', [
            'event' => ['name' => $event->name, 'colors' => $event->colors()],
            'tenant' => ['displayName' => $branding->display_name ?? $tenant->name, 'logoUrl' => $branding->brandFileUrl(BrandFile::Logo)],
            'ticket' => ['name' => $card->name, 'entered' => $card->entered_at !== null],
            'playUrl' => QuizDeviceCookie::path($event, $quiz).'?card='.$card->code,
            'requiresArrival' => $quiz->requires_arrival,
        ]);
    }

    /**
     * @return array{code: string, name: string}|null
     */
    private function linkedCard(Request $request, Quiz $quiz): ?array
    {
        if (! $request->filled('card')) {
            return null;
        }

        $card = $quiz->rehearsalCards()->where('code', (string) $request->query('card'))->first();

        return $card === null ? null : ['code' => $card->code, 'name' => $card->name];
    }

    /**
     * Bind this phone to the rehearsal : a first name, or the QR code of a fictitious card.
     */
    public function joinTrial(JoinQuizRehearsalRequest $request, JoinQuizRehearsal $join): RedirectResponse
    {
        [, $event, $quiz] = $this->resolve($request);

        try {
            $name = $request->validated('name');
            $card = $request->validated('qr');
            $token = $join->handle(
                $quiz,
                $name === null ? null : (string) $name,
                $card === null ? null : (string) $card,
                QuizDeviceCookie::player($request, $quiz),
            );
        } catch (QuizJoinRefused $refused) {
            return back()->with('quizRefusal', $refused->reason);
        }

        return redirect()->to(QuizDeviceCookie::path($event, $quiz))->withCookie(QuizDeviceCookie::make($event, $token, $quiz));
    }

    public function answer(SubmitQuizAnswerRequest $request, SubmitQuizAnswer $submit): RedirectResponse
    {
        [, , $quiz] = $this->resolve($request);
        $player = QuizDeviceCookie::player($request, $quiz);

        if ($player === null) {
            throw ValidationException::withMessages(['answer' => __('quiz.guest.not_playing')]);
        }

        $question = QuizQuestion::whereKey((int) $request->validated('question_id'))
            ->whereHas('round', fn ($round) => $round->where('quiz_id', $quiz->id))
            ->first();

        if ($question === null) {
            throw ValidationException::withMessages(['answer' => __('quiz.guest.invalid_answer')]);
        }

        $submit->handle($player, $question, $request->validated('option_ids'));

        return back();
    }

    /**
     * @return array{0: Tenant, 1: Event, 2: Quiz}
     */
    private function resolve(Request $request): array
    {
        $tenant = Tenant::current();
        abort_if(! $tenant, 404);

        $event = Event::where('public_token', (string) $request->route('token'))->first();
        abort_if(! $event || ! $event->isPublished(), 404);

        $code = $request->route('code');
        $quiz = $code === null
            ? Quiz::existingFor($event)
            : Quiz::where('event_id', $event->id)->where('is_rehearsal', true)->where('rehearsal_code', (string) $code)->first();
        abort_if($quiz === null, 404);

        return [$tenant, $event, $quiz];
    }

    private function signedTicket(Event $event, mixed $ticketId, mixed $signature): ?Ticket
    {
        $ticket = Ticket::with('registration')->find((int) $ticketId);

        if ($ticket === null
            || $ticket->registration->event_id !== $event->id
            || ! hash_equals($ticket->shareSignature(), (string) $signature)) {
            return null;
        }

        return $ticket;
    }

    /**
     * The ticket the guest came from (button « Jouer » of the ticket page), offered for one tap.
     *
     * @return array{id: int, signature: string, name: string}|null
     */
    private function linkedTicket(Request $request, Event $event): ?array
    {
        if (! $request->filled('ticket')) {
            return null;
        }

        $ticket = $this->signedTicket($event, $request->query('ticket'), $request->query('signature'));

        if ($ticket === null || $ticket->registration->status !== RegistrationStatus::Confirmed) {
            return null;
        }

        return ['id' => $ticket->id, 'signature' => $ticket->shareSignature(), 'name' => $ticket->holderName()];
    }

    /**
     * The player's results once the game is over : the phone that played, or whoever holds the signed
     * link of the ticket, le cookie du telephone ne durant qu'une journee.
     *
     * @return array{wins: array<int, int>, questions: array<int, array<string, mixed>>}|null
     */
    private function history(Request $request, Event $event, Quiz $quiz, ?QuizPlayer $player): ?array
    {
        if (! $quiz->resultsAreVisible()) {
            return null;
        }

        if ($player === null && ! $quiz->is_rehearsal && $request->filled('ticket')) {
            $ticket = $this->signedTicket($event, $request->query('ticket'), $request->query('signature'));
            $player = $ticket === null
                ? null
                : QuizPlayer::where('quiz_id', $quiz->id)->where('ticket_id', $ticket->id)->first();
        }

        return $player === null ? null : QuizPlayerHistory::for($quiz, $player);
    }

    /**
     * What this player gets from the current question : known from the reveal, the draw from the draw.
     *
     * @return array{questionId: int, answered: bool, correct: bool|null, won: bool}|null
     */
    private function result(Quiz $quiz, QuizPlayer $player): ?array
    {
        if ($quiz->current_question_id === null || ! in_array($quiz->phase, [QuizPhase::Revealed, QuizPhase::Drawn], true)) {
            return null;
        }

        $answer = QuizAnswer::where('quiz_player_id', $player->id)->where('quiz_question_id', $quiz->current_question_id)->first();
        $draw = $quiz->phase === QuizPhase::Drawn ? QuizDraw::where('quiz_question_id', $quiz->current_question_id)->first() : null;

        return [
            'questionId' => $quiz->current_question_id,
            'answered' => $answer !== null,
            'correct' => $answer?->is_correct,
            'won' => $draw !== null && $draw->winner_player_id === $player->id,
        ];
    }
}
