<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\HostQuiz;
use App\Enums\EventStatus;
use App\Enums\QuizPhase;
use App\Enums\TenantPermission;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Quiz\QuizStatePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * L'animation du jeu (spec, « Machine a etats » et « Temps reel ») : gestes dans l'ordre, diffusion,
 * et jamais la bonne reponse dans une charge utile avant la revelation.
 */
class HostQuizTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    /**
     * @return array{tenant: Tenant, owner: User, event: Event, quiz: Quiz, first: QuizQuestion, second: QuizQuestion}
     */
    private function game(): array
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);

        [$first, $second] = $tenant->asCurrent(function () use ($quiz) {
            $late = QuizRound::factory()->create(['quiz_id' => $quiz->id, 'position' => 2, 'name' => 'Deuxieme']);
            $early = QuizRound::factory()->create(['quiz_id' => $quiz->id, 'position' => 1, 'name' => 'Premiere']);

            return [
                QuizQuestion::factory()->single('C')->create(['quiz_round_id' => $early->id, 'position' => 1]),
                QuizQuestion::factory()->multiple()->create(['quiz_round_id' => $late->id, 'position' => 1]),
            ];
        });

        return compact('tenant', 'owner', 'event', 'quiz', 'first', 'second');
    }

    public function test_lancer_ouvre_la_premiere_question_non_jouee_et_la_diffuse(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz, 'first' => $first] = $this->game();

        $this->actingAs($owner)->post(route('tenants.events.quiz.open-next', [$tenant, $event]))->assertSessionHasNoErrors();

        $tenant->asCurrent(function () use ($quiz, $first) {
            $quiz->refresh();
            $this->assertSame(QuizPhase::Open, $quiz->phase);
            $this->assertSame($first->id, $quiz->current_question_id);
            $this->assertSame(20, (int) $quiz->opened_at->diffInSeconds($quiz->closes_at));
            $this->assertTrue($first->fresh()->isPlayed());
        });

        EventBus::assertDispatched(QuizStateChanged::class, fn (QuizStateChanged $sent) => $sent->state['phase'] === 'open'
            && $sent->state['question']['id'] === $first->id
            && $sent->state['question']['position'] === 1
            && $sent->state['question']['total'] === 2);
    }

    public function test_aucune_charge_utile_ne_porte_la_bonne_reponse_avant_la_revelation(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz] = $this->game();

        $tenant->asCurrent(function () use ($quiz, $owner) {
            app(HostQuiz::class)->openNext($quiz, $owner);
            $open = json_encode(QuizStatePresenter::forScreen($quiz));
            app(HostQuiz::class)->close($quiz, $owner);
            $closed = json_encode(QuizStatePresenter::forPlayer($quiz));

            foreach ([$open, $closed] as $payload) {
                $this->assertStringNotContainsString('is_correct', (string) $payload);
                $this->assertStringNotContainsString('isCorrect', (string) $payload);
                $this->assertStringContainsString('"correctOptionIds":null', (string) $payload);
            }
        });

        EventBus::assertDispatched(QuizStateChanged::class, fn (QuizStateChanged $sent) => $sent->state['correctOptionIds'] === null);
        EventBus::assertNotDispatched(QuizStateChanged::class, fn (QuizStateChanged $sent) => $sent->state['correctOptionIds'] !== null);
    }

    public function test_la_reponse_devient_lisible_a_la_revelation(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz, 'first' => $first] = $this->game();

        $tenant->asCurrent(function () use ($quiz, $owner, $first) {
            app(HostQuiz::class)->openNext($quiz, $owner);
            $this->travel(23)->seconds();
            app(HostQuiz::class)->reveal($quiz, $owner);

            $state = QuizStatePresenter::forScreen($quiz);
            $this->assertSame('revealed', $state['phase']);
            $this->assertSame($first->fresh()->load('options')->correctOptionIds(), $state['correctOptionIds']);
            $this->assertSame(0, $state['correctCount']);
        });
    }

    public function test_on_ne_lance_pas_une_question_pendant_qu_une_autre_est_ouverte(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event] = $this->game();
        $url = route('tenants.events.quiz.open-next', [$tenant, $event]);

        $this->actingAs($owner)->post($url)->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($url)->assertSessionHasErrors('quiz');
    }

    public function test_reveler_avant_la_fin_du_temps_et_de_la_tolerance_est_refuse(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz] = $this->game();

        $tenant->asCurrent(function () use ($quiz, $owner) {
            app(HostQuiz::class)->openNext($quiz, $owner);
            app(HostQuiz::class)->close($quiz, $owner);

            // Clos tout de suite : les deux secondes de tolerance courent encore.
            $this->expectException(ValidationException::class);
            app(HostQuiz::class)->reveal($quiz, $owner);
        });
    }

    public function test_la_page_d_animation_reprend_la_phase_et_la_question_courantes(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz, 'first' => $first] = $this->game();

        $tenant->asCurrent(fn () => app(HostQuiz::class)->openNext($quiz, $owner));

        $this->actingAs($owner)
            ->get(route('tenants.events.quiz.host', [$tenant, $event]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('events/quiz-host')
                ->where('state.phase', 'open')
                ->where('state.question.id', $first->id)
                ->where('state.correctOptionIds', null)
                ->where('channel.name', "quiz.{$tenant->id}.{$quiz->id}"));
    }

    public function test_le_canal_porte_l_organisation_et_le_jeu(): void
    {
        ['tenant' => $tenant, 'quiz' => $quiz] = $this->game();

        $tenant->asCurrent(fn () => $this->assertSame("quiz.{$tenant->id}.{$quiz->id}", $quiz->channelName()));
    }

    public function test_terminer_ferme_le_jeu(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz] = $this->game();

        $this->actingAs($owner)->post(route('tenants.events.quiz.end', [$tenant, $event]))->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('tenants.events.quiz.open-next', [$tenant, $event]))->assertSessionHasErrors('quiz');

        $tenant->asCurrent(fn () => $this->assertSame(QuizPhase::Ended, $quiz->fresh()->phase));
    }

    public function test_un_evenement_cloture_ne_s_anime_plus(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event] = $this->game();
        $tenant->asCurrent(fn () => $event->forceFill(['status' => EventStatus::Closed])->save());

        $this->actingAs($owner)->post(route('tenants.events.quiz.open-next', [$tenant, $event]))->assertSessionHasErrors('quiz');
    }

    public function test_autorisations_de_l_animation(): void
    {
        EventBus::fake([QuizStateChanged::class]);
        ['tenant' => $tenant, 'event' => $event] = $this->game();
        $host = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $reader = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizManage]);
        $stranger = User::factory()->withTwoFactor()->create();
        $screen = route('tenants.events.quiz.host', [$tenant, $event]);

        $this->actingAs($host)->get($screen)->assertOk();
        $this->actingAs($reader)->get($screen)->assertForbidden();
        $this->actingAs($reader)->post(route('tenants.events.quiz.open-next', [$tenant, $event]))->assertForbidden();
        $this->actingAs($stranger)->get($screen)->assertNotFound();
    }
}
