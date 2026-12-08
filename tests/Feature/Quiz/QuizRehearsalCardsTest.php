<?php

namespace Tests\Feature\Quiz;

use App\Enums\TenantPermission;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRehearsalCard;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * La demonstration comme le jour J (decision du 2026-12-08) : une copie des questions importees,
 * des cartes fictives a scanner et l'entree simulee, sans toucher aux inscriptions ni au vrai jeu.
 */
class QuizRehearsalCardsTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Event $event;

    private Quiz $quiz;

    private QuizQuestion $realQuestion;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class]);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->tenant = $this->quizTenant($this->owner);
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $this->realQuestion = $this->tenant->asCurrent(fn () => QuizQuestion::factory()->single()->create([
            'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $this->quiz->id])->id,
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function prepare(array $data = []): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('tenants.events.quiz.rehearsal.store', [$this->tenant, $this->event]), $data);
    }

    private function rehearsal(): Quiz
    {
        return $this->tenant->asCurrent(fn () => Quiz::rehearsalOf($this->event));
    }

    private function card(): QuizRehearsalCard
    {
        return $this->tenant->asCurrent(fn () => QuizRehearsalCard::orderBy('id')->firstOrFail());
    }

    /**
     * @param  array<string, string>  $data
     */
    private function join(array $data): TestResponse
    {
        $path = "e/{$this->event->public_token}/quiz/trial/{$this->rehearsal()->rehearsal_code}/join";

        return $this->post($this->publicUrl($this->tenant, $path), $data);
    }

    public function test_par_defaut_l_essai_ne_devoile_pas_les_vraies_questions(): void
    {
        $this->prepare()->assertSessionHasNoErrors();

        $this->assertSame(Quiz::SourceDemo, $this->rehearsal()->rehearsal_source);
    }

    public function test_sur_choix_l_essai_copie_les_questions_importees(): void
    {
        $this->prepare(['source' => 'real'])->assertSessionHasNoErrors();

        $rehearsal = $this->rehearsal();
        $this->assertSame(Quiz::SourceReal, $rehearsal->rehearsal_source);
        $this->tenant->asCurrent(function () use ($rehearsal) {
            $copy = $rehearsal->orderedQuestions()->sole();
            $this->assertSame($this->realQuestion->prompt, $copy->prompt);
            $this->assertNotSame($this->realQuestion->id, $copy->id);
            $this->assertFalse($copy->isPlayed());
        });
    }

    public function test_l_essai_avec_les_questions_importees_est_reserve_a_qui_prepare_le_jeu(): void
    {
        $this->prepare(['source' => 'real']);
        $host = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $editor = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizManage]);
        $screen = route('tenants.events.quiz.rehearsal.host', [$this->tenant, $this->event]);
        $openNext = route('tenants.events.quiz.rehearsal.open-next', [$this->tenant, $this->event]);

        $this->actingAs($host)->get($screen)->assertForbidden();
        $this->actingAs($host)->post($openNext)->assertForbidden();
        $this->actingAs($editor)->get($screen)->assertOk();
        $this->actingAs($editor)->post($openNext)->assertSessionHasNoErrors();
    }

    public function test_l_essai_peut_se_limiter_aux_premieres_questions_importees(): void
    {
        $this->tenant->asCurrent(fn () => QuizQuestion::factory()->single()->count(3)->sequence(
            ['position' => 2, 'prompt' => 'Deuxieme ?'], ['position' => 3, 'prompt' => 'Troisieme ?'], ['position' => 4, 'prompt' => 'Quatrieme ?'],
        )->create(['quiz_round_id' => $this->realQuestion->quiz_round_id]));

        $this->prepare(['source' => 'real', 'questions' => 2])->assertSessionHasNoErrors();

        $rehearsal = $this->rehearsal();
        $this->tenant->asCurrent(function () use ($rehearsal) {
            $this->assertSame(2, $rehearsal->questions()->count());
            $this->assertSame($this->realQuestion->prompt, $rehearsal->orderedQuestions()->first()?->prompt);
            $this->assertSame(4, $this->quiz->questions()->count());
        });

        $this->prepare(['source' => 'real', 'questions' => 0])->assertSessionHasErrors('questions');
    }

    public function test_l_ecran_d_essai_dit_quelles_questions_il_joue(): void
    {
        $this->prepare(['source' => 'real']);

        $this->actingAs($this->owner)
            ->get(route('tenants.events.quiz.rehearsal.host', [$this->tenant, $this->event]))
            ->assertInertia(fn ($page) => $page->where('rehearsalSource', 'real'));
    }

    public function test_les_cartes_fictives_ont_un_nom_et_un_code_uniques(): void
    {
        $this->prepare(['cards' => 3])->assertSessionHasNoErrors();

        $this->tenant->asCurrent(function () {
            $cards = QuizRehearsalCard::all();
            $this->assertCount(3, $cards);
            $this->assertCount(3, $cards->pluck('code')->unique());
            $this->assertCount(3, $cards->pluck('name')->unique());
            $this->assertSame(64, strlen($cards->first()->code));
        });
    }

    public function test_une_carte_ne_joue_qu_apres_le_scan_simule_a_l_entree(): void
    {
        $this->tenant->asCurrent(fn () => $this->quiz->update(['requires_arrival' => true]));
        $this->prepare(['cards' => 1]);
        $card = $this->card();

        $this->join(['qr' => $card->code])->assertSessionHas('quizRefusal', 'not_arrived');

        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.rehearsal.cards.enter', [$this->tenant, $this->event, $card->id]))
            ->assertSessionHasNoErrors();

        $this->join(['qr' => $card->code])->assertSessionMissing('quizRefusal')->assertRedirect();
        $this->tenant->asCurrent(function () use ($card) {
            $player = QuizPlayer::where('rehearsal_card_id', $card->id)->sole();
            $this->assertNull($player->ticket_id);
            $this->assertSame($card->name, $player->displayName());
        });
    }

    public function test_une_carte_deja_liee_ou_inconnue_est_refusee(): void
    {
        $this->tenant->asCurrent(fn () => $this->quiz->update(['requires_arrival' => false]));
        $this->prepare(['cards' => 1]);
        $card = $this->card();

        $this->join(['qr' => $card->code])->assertRedirect();
        $this->join(['qr' => $card->code])->assertSessionHas('quizRefusal', 'already_bound');
        $this->join(['qr' => str_repeat('b', 64)])->assertSessionHas('quizRefusal', 'invalid_ticket');
        // Avec des cartes, un prenom seul ne suffit pas : le jour J non plus.
        $this->join(['name' => 'Aya'])->assertSessionHas('quizRefusal', 'invalid_ticket');

        $this->tenant->asCurrent(fn () => $this->assertSame(1, QuizPlayer::count()));
    }

    public function test_chaque_carte_a_un_billet_en_ligne_a_envoyer_qui_propose_de_jouer(): void
    {
        $this->prepare(['cards' => 1]);
        $card = $this->card();
        $path = "e/{$this->event->public_token}/quiz/trial/{$this->rehearsal()->rehearsal_code}";
        $ticketUrl = $this->publicUrl($this->tenant, "{$path}/ticket/{$card->code}");

        $this->actingAs($this->owner)
            ->get(route('tenants.events.quiz.rehearsal.cards', [$this->tenant, $this->event]))
            ->assertInertia(fn ($page) => $page->where('cards.0.ticketUrl', $ticketUrl));

        $this->get($ticketUrl)->assertOk()->assertInertia(fn ($page) => $page
            ->component('public/quiz-trial-ticket')
            ->where('ticket.name', $card->name)
            ->where('playUrl', "/{$path}?card={$card->code}"));
        $this->get($this->publicUrl($this->tenant, "{$path}?card={$card->code}"))
            ->assertInertia(fn ($page) => $page->where('linkedCard.name', $card->name)->where('linkedCard.code', $card->code));
        $this->get($this->publicUrl($this->tenant, "{$path}/ticket/".str_repeat('c', 64)))->assertNotFound();
    }

    public function test_la_page_des_cartes_est_reservee_a_qui_prepare_le_jeu(): void
    {
        $this->prepare(['cards' => 2]);
        $host = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $page = route('tenants.events.quiz.rehearsal.cards', [$this->tenant, $this->event]);

        $this->actingAs($this->owner)->get($page)->assertOk()
            ->assertInertia(fn ($page) => $page->component('events/quiz-rehearsal-cards')->has('cards', 2));
        $this->actingAs($host)->get($page)->assertForbidden();
        $this->actingAs($host)
            ->post(route('tenants.events.quiz.rehearsal.cards.enter', [$this->tenant, $this->event, $this->card()->id]))
            ->assertForbidden();
        $this->actingAs(User::factory()->withTwoFactor()->create())->get($page)->assertNotFound();
    }
}
