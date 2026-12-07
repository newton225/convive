<?php

namespace Tests\Feature\Quiz;

use App\Enums\AuditLogType;
use App\Enums\TenantPermission;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizDraw;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * La liste des gagnants (spec, « Gagnants ») : un tirage par question, le lot remis apres
 * verification du billet, et la liberation d'un telephone perdu, tous journalises.
 */
class QuizWinnersTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Event $event;

    private Quiz $quiz;

    private QuizPlayer $player;

    private QuizDraw $draw;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class]);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->tenant = $this->quizTenant($this->owner);
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $ticket = $this->quizTicket($this->tenant, $this->event, name: 'Kouame Aya');

        [$this->player, $this->draw] = $this->tenant->asCurrent(function () use ($ticket) {
            $question = QuizQuestion::factory()->single()->played()->create([
                'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $this->quiz->id])->id,
                'prompt' => 'Quel prophete a confronte David ?',
            ]);
            $player = QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $this->quiz->id]);

            return [$player, QuizDraw::factory()->create([
                'quiz_question_id' => $question->id,
                'winner_player_id' => $player->id,
                'eligible_count' => 4,
                'drawn_by_user_id' => $this->owner->id,
            ])];
        });
    }

    public function test_la_liste_montre_chaque_tirage_avec_le_gagnant(): void
    {
        $this->actingAs($this->owner)
            ->get(route('tenants.events.quiz.winners', [$this->tenant, $this->event]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('events/quiz-winners')
                ->where('draws.0.prompt', 'Quel prophete a confronte David ?')
                ->where('draws.0.questionPosition', 1)
                ->where('draws.0.winner.name', 'Kouame Aya')
                ->where('draws.0.eligibleCount', 4)
                ->where('draws.0.handedOutAt', null)
                ->where('meta.total', 1));
    }

    public function test_l_onglet_des_joueurs_liste_les_telephones(): void
    {
        $this->actingAs($this->owner)
            ->get(route('tenants.events.quiz.winners', [$this->tenant, $this->event, 'filter' => ['tab' => 'players']]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'players')
                ->where('players.0.name', 'Kouame Aya')
                ->where('players.0.bound', true)
                ->where('draws', null));
    }

    public function test_marquer_un_lot_remis_se_journalise(): void
    {
        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.draws.handed-out', [$this->tenant, $this->event, $this->draw]))
            ->assertRedirect();

        $this->tenant->asCurrent(function () {
            $draw = $this->draw->fresh();
            $this->assertNotNull($draw->handed_out_at);
            $this->assertSame($this->owner->id, (int) $draw->handed_out_by_user_id);
            $this->assertSame(1, Activity::where('description', AuditLogType::QuizPrizeHandedOut->value)->count());
        });
    }

    public function test_liberer_un_joueur_se_journalise(): void
    {
        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.players.release', [$this->tenant, $this->event, $this->player]))
            ->assertRedirect();

        $this->tenant->asCurrent(function () {
            $player = $this->player->fresh();
            $this->assertNull($player->device_token_hash);
            $this->assertNotNull($player->released_at);
            $this->assertSame(1, Activity::where('description', AuditLogType::QuizPlayerReleased->value)->count());
        });
    }

    public function test_un_tirage_d_un_autre_evenement_recoit_404(): void
    {
        $otherEvent = $this->quizEvent($this->tenant);

        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.draws.handed-out', [$this->tenant, $otherEvent, $this->draw]))
            ->assertNotFound();
    }

    public function test_autorisations_de_la_liste_des_gagnants(): void
    {
        $host = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $editor = $this->quizMember($this->tenant, [TenantPermission::EventsView, TenantPermission::QuizManage]);
        $stranger = User::factory()->withTwoFactor()->create();
        $list = route('tenants.events.quiz.winners', [$this->tenant, $this->event]);

        $this->actingAs($host)->get($list)->assertOk();
        $this->actingAs($editor)->get($list)->assertForbidden();
        $this->actingAs($editor)->post(route('tenants.events.quiz.players.release', [$this->tenant, $this->event, $this->player]))->assertForbidden();
        $this->actingAs($stranger)->get($list)->assertNotFound();
    }
}
