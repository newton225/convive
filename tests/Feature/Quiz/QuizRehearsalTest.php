<?php

namespace Tests\Feature\Quiz;

use App\Enums\AuditLogType;
use App\Enums\QuizPhase;
use App\Enums\TenantPermission;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Quiz\QuizDeviceCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * La partie d'essai (decision du 2026-12-07) : un jeu a part, fait de questions de demonstration,
 * que l'on rejoint avec un prenom sans billet. Le vrai jeu n'en est jamais touche.
 */
class QuizRehearsalTest extends TestCase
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

    private function prepare(?User $actor = null): TestResponse
    {
        // La demonstration : la copie des vraies questions a ses propres tests (QuizRehearsalCardsTest).
        return $this->actingAs($actor ?? $this->owner)->post(route('tenants.events.quiz.rehearsal.store', [$this->tenant, $this->event]), ['source' => 'demo']);
    }

    private function rehearsal(): ?Quiz
    {
        return $this->tenant->asCurrent(fn () => Quiz::rehearsalOf($this->event));
    }

    private function trialPath(Quiz $rehearsal, string $suffix = ''): string
    {
        return "e/{$this->event->public_token}/quiz/trial/{$rehearsal->rehearsal_code}{$suffix}";
    }

    private function joinTrial(Quiz $rehearsal, string $name): TestResponse
    {
        return $this->post($this->publicUrl($this->tenant, $this->trialPath($rehearsal, '/join')), ['name' => $name]);
    }

    public function test_preparer_l_essai_cree_un_jeu_a_part_avec_des_questions_de_demonstration(): void
    {
        $this->prepare()->assertSessionHasNoErrors()->assertRedirect();

        $rehearsal = $this->rehearsal();
        $this->assertNotNull($rehearsal);
        $this->assertTrue($rehearsal->is_rehearsal);
        $this->assertFalse($rehearsal->requires_arrival);
        $this->assertSame(64, strlen((string) $rehearsal->rehearsal_code));

        $this->tenant->asCurrent(function () use ($rehearsal) {
            $this->assertGreaterThanOrEqual(3, $rehearsal->questions()->count());
            $this->assertSame($this->quiz->id, Quiz::forEvent($this->event)->id);
            $this->assertSame(1, $this->quiz->questions()->count());
            $this->assertSame($this->realQuestion->prompt, $this->quiz->orderedQuestions()->sole()->prompt);
        });
    }

    public function test_recommencer_l_essai_repart_de_zero_avec_un_nouveau_code(): void
    {
        $this->prepare();
        $first = $this->rehearsal();
        $this->joinTrial($first, 'Aya')->assertRedirect();

        $this->prepare()->assertSessionHasNoErrors();
        $second = $this->rehearsal();

        $this->assertNotSame($first->rehearsal_code, $second->rehearsal_code);
        $this->tenant->asCurrent(function () use ($second) {
            $this->assertSame(1, Quiz::where('event_id', $this->event->id)->where('is_rehearsal', true)->count());
            $this->assertSame(0, $second->players()->count());
        });
    }

    public function test_un_telephone_rejoint_l_essai_avec_un_prenom_sans_billet(): void
    {
        $this->prepare();
        $rehearsal = $this->rehearsal();

        $response = $this->joinTrial($rehearsal, '  Aya  ');

        $response->assertRedirect('/'.$this->trialPath($rehearsal));
        $cookie = $response->getCookie(QuizDeviceCookie::RehearsalName);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/'.$this->trialPath($rehearsal), $cookie->getPath());

        $this->tenant->asCurrent(function () use ($rehearsal, $cookie) {
            $player = QuizPlayer::where('quiz_id', $rehearsal->id)->sole();
            $this->assertNull($player->ticket_id);
            $this->assertSame('Aya', $player->display_name);
            $this->assertSame('Aya', $player->displayName());
            $this->assertSame(QuizPlayer::hashToken((string) $cookie->getValue()), $player->device_token_hash);
            $this->assertSame(0, $this->quiz->players()->count());
        });
    }

    public function test_un_prenom_est_exige_pour_rejoindre_l_essai(): void
    {
        $this->prepare();

        $this->joinTrial($this->rehearsal(), '   ')->assertSessionHasErrors('name');
    }

    public function test_un_code_d_essai_inconnu_recoit_404(): void
    {
        $this->prepare();

        $this->get($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/trial/".str_repeat('a', 64)))->assertNotFound();
        $this->post($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/trial/".str_repeat('a', 64).'/join'), ['name' => 'Aya'])->assertNotFound();
        $this->get($this->publicUrl($this->tenant, $this->trialPath($this->rehearsal())))->assertOk();
    }

    public function test_le_lien_du_vrai_jeu_ne_mene_jamais_a_l_essai(): void
    {
        $this->prepare();
        $rehearsal = $this->rehearsal();

        $this->get($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz"))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('channel.name', $this->tenant->asCurrent(fn () => $this->quiz->channelName()))
                ->where('rehearsal', null));
        $this->get($this->publicUrl($this->tenant, $this->trialPath($rehearsal)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('channel.name', $this->tenant->asCurrent(fn () => $rehearsal->channelName()))
                ->where('rehearsal.code', $rehearsal->rehearsal_code));
    }

    public function test_l_essai_se_joue_et_se_tire_sans_toucher_au_vrai_jeu(): void
    {
        $this->prepare();
        $rehearsal = $this->rehearsal();
        $device = $this->joinTrial($rehearsal, 'Aya')->getCookie(QuizDeviceCookie::RehearsalName)?->getValue();

        $this->actingAs($this->owner)->post(route('tenants.events.quiz.rehearsal.open-next', [$this->tenant, $this->event]))->assertSessionHasNoErrors();

        $question = $this->tenant->asCurrent(fn () => $rehearsal->refresh()->currentQuestion()->with('options')->firstOrFail());
        $this->withCookie(QuizDeviceCookie::RehearsalName, (string) $device)
            ->post($this->publicUrl($this->tenant, $this->trialPath($rehearsal, '/answers')), [
                'question_id' => $question->id,
                'option_ids' => $question->correctOptionIds(),
            ])->assertSessionHasNoErrors();

        $this->travel($question->duration_seconds + Quiz::GraceSeconds + 1)->seconds();
        $this->actingAs($this->owner)->post(route('tenants.events.quiz.rehearsal.reveal', [$this->tenant, $this->event]))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('tenants.events.quiz.rehearsal.end', [$this->tenant, $this->event]))->assertSessionHasNoErrors();

        $this->tenant->asCurrent(function () use ($rehearsal) {
            $award = QuizAward::where('quiz_id', $rehearsal->id)->sole();
            $this->assertSame('Aya', $award->player?->displayName());
            $this->assertSame(1, $award->points);
            $this->assertSame(QuizPhase::Ended, $rehearsal->refresh()->phase);

            $this->quiz->refresh();
            $this->assertSame(QuizPhase::Idle, $this->quiz->phase);
            $this->assertNull($this->quiz->started_at);
            $this->assertFalse($this->realQuestion->fresh()->isPlayed());
        });
    }

    public function test_l_ecran_d_essai_projette_le_qr_de_l_essai(): void
    {
        $this->prepare();
        $rehearsal = $this->rehearsal();

        $this->actingAs($this->owner)
            ->get(route('tenants.events.quiz.rehearsal.host', [$this->tenant, $this->event]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('events/quiz-host')
                ->where('rehearsal', true)
                ->where('joinUrl', $this->publicUrl($this->tenant, $this->trialPath($rehearsal))));
    }

    public function test_sans_essai_prepare_l_ecran_d_essai_recoit_404(): void
    {
        $this->actingAs($this->owner)->get(route('tenants.events.quiz.rehearsal.host', [$this->tenant, $this->event]))->assertNotFound();
        $this->actingAs($this->owner)->post(route('tenants.events.quiz.rehearsal.open-next', [$this->tenant, $this->event]))->assertNotFound();
    }

    public function test_effacer_l_essai_supprime_tout_et_l_inscrit_au_journal(): void
    {
        $this->prepare();
        $this->joinTrial($this->rehearsal(), 'Aya');

        $this->actingAs($this->owner)
            ->delete(route('tenants.events.quiz.rehearsal.destroy', [$this->tenant, $this->event]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertNull($this->rehearsal());
        $this->tenant->asCurrent(function () {
            $this->assertSame(0, QuizPlayer::whereNull('ticket_id')->count());
            $this->assertSame(1, $this->quiz->questions()->count());

            $logged = Activity::query()->where('subject_id', $this->event->id)->pluck('description')->all();
            $this->assertContains(AuditLogType::QuizRehearsalPrepared->value, $logged);
            $this->assertContains(AuditLogType::QuizRehearsalErased->value, $logged);
        });
    }

    public function test_autorisations_de_l_essai(): void
    {
        $this->prepare();
        $host = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $editor = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizManage]);
        $stranger = User::factory()->withTwoFactor()->create();
        $screen = route('tenants.events.quiz.rehearsal.host', [$this->tenant, $this->event]);

        $this->actingAs($host)->get($screen)->assertOk();
        $this->prepare($host)->assertForbidden();
        $this->actingAs($host)->delete(route('tenants.events.quiz.rehearsal.destroy', [$this->tenant, $this->event]))->assertForbidden();

        $this->prepare($editor)->assertSessionHasNoErrors();
        $this->actingAs($editor)->get($screen)->assertForbidden();

        $this->prepare($stranger)->assertNotFound();
        $this->actingAs($stranger)->get($screen)->assertNotFound();
    }
}
