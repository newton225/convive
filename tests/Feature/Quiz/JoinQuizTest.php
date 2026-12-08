<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\HostQuiz;
use App\Events\Quiz\QuizPlayerCountChanged;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Quiz\QuizDeviceCookie;
use App\Support\Quiz\QuizStatePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Un invite rejoint le jeu depuis son telephone (spec, « Cote invite ») : par le lien de son
 * billet ou le QR d'un billet imprime, un telephone par billet.
 */
class JoinQuizTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private Event $event;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class, QuizPlayerCountChanged::class]);
        $this->tenant = $this->quizTenant();
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $this->tenant->asCurrent(fn () => QuizQuestion::factory()->single()->create([
            'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $this->quiz->id])->id,
        ]));
    }

    private function joinByLink(Ticket $ticket, ?string $device = null): TestResponse
    {
        $request = $device === null ? $this : $this->withCookie(QuizDeviceCookie::Name, $device);

        return $request->post($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/join"), [
            'ticket' => $ticket->id,
            'signature' => $ticket->shareSignature(),
        ]);
    }

    private function deviceToken(TestResponse $response): string
    {
        return (string) $response->getCookie(QuizDeviceCookie::Name)?->getValue();
    }

    public function test_un_billet_entre_rejoint_par_le_lien_de_son_billet(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);

        $response = $this->joinByLink($ticket);

        $response->assertRedirect(QuizDeviceCookie::path($this->event));
        $cookie = $response->getCookie(QuizDeviceCookie::Name);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame("/e/{$this->event->public_token}/quiz", $cookie->getPath());

        $this->tenant->asCurrent(function () use ($ticket, $response) {
            $player = QuizPlayer::where('ticket_id', $ticket->id)->sole();
            $this->assertSame(QuizPlayer::hashToken($this->deviceToken($response)), $player->device_token_hash);
        });
    }

    public function test_un_billet_imprime_rejoint_par_son_qr(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $qr = $this->tenant->asCurrent(fn () => $ticket->signedToken());

        $this->post($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/join"), ['qr' => $qr])
            ->assertRedirect(QuizDeviceCookie::path($this->event))
            ->assertCookie(QuizDeviceCookie::Name);

        $this->tenant->asCurrent(fn () => $this->assertSame(1, QuizPlayer::where('ticket_id', $ticket->id)->count()));
    }

    public function test_un_qr_qui_n_est_pas_un_billet_de_l_evenement_est_refuse_avec_un_message(): void
    {
        $this->post($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/join"), ['qr' => 'pas-un-billet'])
            ->assertSessionHas('quizRefusal', 'invalid_ticket')
            ->assertCookieMissing(QuizDeviceCookie::Name);
    }

    public function test_un_billet_non_entre_est_refuse_avec_un_message_utile(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event, arrived: false);

        $this->joinByLink($ticket)->assertSessionHas('quizRefusal', 'not_arrived')->assertCookieMissing(QuizDeviceCookie::Name);

        $this->tenant->asCurrent(fn () => $this->assertSame(0, QuizPlayer::count()));
    }

    public function test_sans_exigence_d_arrivee_un_billet_confirme_rejoint(): void
    {
        $this->tenant->asCurrent(fn () => $this->quiz->update(['requires_arrival' => false]));
        $ticket = $this->quizTicket($this->tenant, $this->event, arrived: false);

        $this->joinByLink($ticket)->assertCookie(QuizDeviceCookie::Name);
    }

    public function test_un_billet_deja_lie_a_un_autre_telephone_est_refuse(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $this->joinByLink($ticket);
        $this->flushSession();

        $this->joinByLink($ticket)->assertSessionHas('quizRefusal', 'already_bound');
    }

    public function test_un_joueur_libere_peut_rejoindre_depuis_un_autre_telephone(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $first = $this->deviceToken($this->joinByLink($ticket));
        $owner = User::factory()->withTwoFactor()->create();

        $this->tenant->asCurrent(fn () => app(HostQuiz::class)->releasePlayer(QuizPlayer::where('ticket_id', $ticket->id)->sole(), $owner));
        $second = $this->deviceToken($this->joinByLink($ticket));

        $this->assertNotSame('', $second);
        $this->tenant->asCurrent(function () use ($ticket, $first, $second) {
            $player = QuizPlayer::where('ticket_id', $ticket->id)->sole();
            $this->assertSame(QuizPlayer::hashToken($second), $player->device_token_hash);
            $this->assertNotSame(QuizPlayer::hashToken($first), $player->device_token_hash);
        });
    }

    public function test_changer_de_billet_sur_le_meme_telephone_libere_le_precedent(): void
    {
        $first = $this->quizTicket($this->tenant, $this->event, name: 'Premier Invite');
        $second = $this->quizTicket($this->tenant, $this->event, name: 'Second Invite');
        $device = $this->deviceToken($this->joinByLink($first));

        $this->joinByLink($second, $device)->assertCookie(QuizDeviceCookie::Name);

        $this->tenant->asCurrent(function () use ($first) {
            $this->assertNull(QuizPlayer::where('ticket_id', $first->id)->sole()->device_token_hash);
        });
    }

    public function test_une_signature_alteree_ou_un_billet_d_un_autre_evenement_recoit_404(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $otherEvent = $this->quizEvent($this->tenant);
        $otherTicket = $this->quizTicket($this->tenant, $otherEvent);
        $url = $this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/join");

        $this->post($url, ['ticket' => $ticket->id, 'signature' => str_repeat('0', 64)])->assertNotFound();
        $this->post($url, ['ticket' => $otherTicket->id, 'signature' => $otherTicket->shareSignature()])->assertNotFound();
    }

    public function test_un_evenement_sans_jeu_recoit_404(): void
    {
        $otherEvent = $this->quizEvent($this->tenant);

        $this->get($this->publicUrl($this->tenant, "e/{$otherEvent->public_token}/quiz"))->assertNotFound();
    }

    public function test_l_etat_d_un_joueur_qui_arrive_en_cours_de_question_porte_la_question_ouverte(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $question = $this->tenant->asCurrent(fn () => app(HostQuiz::class)->openNext($this->quiz, $owner));
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $device = $this->deviceToken($this->joinByLink($ticket));

        $this->withCookie(QuizDeviceCookie::Name, $device)
            ->get($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz"))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('public/quiz')
                ->where('state.phase', 'open')
                ->where('state.question.id', $question->id)
                ->where('state.correctOptionIds', null)
                ->where('player.name', 'Kouame Aya')
                ->where('player.answeredOptionIds', null));
    }

    public function test_la_page_du_billet_propose_de_jouer_quand_un_jeu_existe(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $this->tenant->asCurrent(fn () => $ticket->load('registration.event'));
        $shareUrl = $this->tenant->asCurrent(fn () => $ticket->shareUrl());

        $this->get((string) $shareUrl)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('quizUrl', QuizDeviceCookie::path($this->event).'?ticket='.$ticket->id.'&signature='.$ticket->shareSignature()));
    }

    public function test_le_nombre_de_joueurs_est_diffuse_a_chaque_arrivee_et_a_chaque_liberation(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);

        $this->joinByLink($ticket)->assertRedirect();

        EventBus::assertDispatched(QuizPlayerCountChanged::class, fn (QuizPlayerCountChanged $sent) => $sent->count === 1);
        // Cree avant d'entrer dans l'organisation : la fabrique ouvre aussi une organisation personnelle.
        $agent = User::factory()->create();
        $this->tenant->asCurrent(function () use ($agent) {
            $this->assertSame(1, QuizStatePresenter::forScreen($this->quiz)['playerCount']);

            app(HostQuiz::class)->releasePlayer(QuizPlayer::sole(), $agent);

            $this->assertSame(0, QuizStatePresenter::forScreen($this->quiz)['playerCount']);
        });
        EventBus::assertDispatched(QuizPlayerCountChanged::class, fn (QuizPlayerCountChanged $sent) => $sent->count === 0);
    }

    public function test_la_page_du_dossier_propose_de_jouer_avec_le_billet_de_l_invite(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);
        $dossier = $this->tenant->asCurrent(fn () => $ticket->load('registration.event')->registration->signedResumeUrl());

        $this->get((string) $dossier)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('public/registration-show')
                ->where('registration.ticket.quizUrl', QuizDeviceCookie::path($this->event).'?ticket='.$ticket->id.'&signature='.$ticket->shareSignature()));
    }

    public function test_la_page_du_jeu_propose_le_billet_venu_du_lien(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event);

        $this->get($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz?ticket={$ticket->id}&signature={$ticket->shareSignature()}"))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('linkedTicket.id', $ticket->id)->where('linkedTicket.name', 'Kouame Aya')->where('player', null));
    }

    public function test_rejoindre_est_limite(): void
    {
        $ticket = $this->quizTicket($this->tenant, $this->event, arrived: false);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->joinByLink($ticket)->assertSessionHas('quizRefusal', 'not_arrived');
        }

        $this->joinByLink($ticket)->assertStatus(429);
    }
}
