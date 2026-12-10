<?php

namespace Tests\Feature\Quiz;

use App\Enums\AuditLogType;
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

    private QuizAward $award;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class]);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->tenant = $this->quizTenant($this->owner);
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $ticket = $this->quizTicket($this->tenant, $this->event, name: 'Kouame Aya');

        [$this->player, $this->award] = $this->tenant->asCurrent(function () use ($ticket) {
            $question = QuizQuestion::factory()->single()->played()->create([
                'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $this->quiz->id])->id,
                'prompt' => 'Quel prophete a confronte David ?',
            ]);
            $player = QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $this->quiz->id]);

            return [$player, QuizAward::create([
                'quiz_id' => $this->quiz->id,
                'quiz_round_id' => $question->quiz_round_id,
                'scope' => QuizAward::scopeForRound($question->quiz_round_id),
                'rank' => 1,
                'quiz_player_id' => $player->id,
                'points' => 4,
                'total_ms' => 9000,
            ])];
        });
    }

    public function test_la_liste_montre_chaque_place_de_podium_avec_son_gagnant(): void
    {
        $this->actingAs($this->owner)
            ->get(route('tenants.events.quiz.winners', [$this->tenant, $this->event]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('events/quiz-winners')
                ->where('awards.0.rank', 1)
                ->where('awards.0.points', 4)
                ->where('awards.0.winner.name', 'Kouame Aya')
                ->where('awards.0.handedOutAt', null)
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
                ->where('awards', null));
    }

    public function test_marquer_un_lot_remis_se_journalise(): void
    {
        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.awards.handed-out', [$this->tenant, $this->event, $this->award]))
            ->assertRedirect();

        $this->tenant->asCurrent(function () {
            $award = $this->award->fresh();
            $this->assertNotNull($award->handed_out_at);
            $this->assertSame($this->owner->id, (int) $award->handed_out_by_user_id);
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

    public function test_un_lot_d_un_autre_evenement_recoit_404(): void
    {
        $otherEvent = $this->quizEvent($this->tenant);

        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.awards.handed-out', [$this->tenant, $otherEvent, $this->award]))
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
