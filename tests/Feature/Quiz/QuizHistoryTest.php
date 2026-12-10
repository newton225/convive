<?php

namespace Tests\Feature\Quiz;

use App\Enums\QuizPhase;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Support\Quiz\QuizDeviceCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * « Mes resultats » (decision du 2026-12-08) : une fois le jeu termine, chacun revoit ses gains et ses
 * reponses, depuis le telephone qui a joue ou par le lien de son billet. Rien avant la fin.
 */
class QuizHistoryTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private Event $event;

    private Quiz $quiz;

    private Ticket $ticket;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        EventBus::fake([QuizStateChanged::class]);
        $this->tenant = $this->quizTenant();
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $this->ticket = $this->quizTicket($this->tenant, $this->event);
        $this->device = bin2hex(random_bytes(32));

        $this->tenant->asCurrent(function () {
            $round = QuizRound::factory()->create(['quiz_id' => $this->quiz->id]);
            // Jouee et designee, jouee sans designation (reponse jamais affichee), pas jouee.
            $drawn = QuizQuestion::factory()->single('C')->create(['quiz_round_id' => $round->id, 'position' => 1]);
            $undrawn = QuizQuestion::factory()->single('A')->create(['quiz_round_id' => $round->id, 'position' => 2]);
            QuizQuestion::factory()->single('B')->create(['quiz_round_id' => $round->id, 'position' => 3]);
            $drawn->update(['played_at' => now(), 'revealed_at' => now()]);
            $undrawn->update(['played_at' => now()]);

            $player = QuizPlayer::factory()->forTicket($this->ticket)->create([
                'quiz_id' => $this->quiz->id,
                'device_token_hash' => QuizPlayer::hashToken($this->device),
            ]);
            QuizAnswer::factory()->create(['quiz_player_id' => $player->id, 'quiz_question_id' => $drawn->id, 'is_correct' => true]);
            QuizAward::create([
                'quiz_id' => $this->quiz->id,
                'quiz_round_id' => $round->id,
                'scope' => QuizAward::scopeForRound($round->id),
                'rank' => 1,
                'quiz_player_id' => $player->id,
                'points' => 1,
                'total_ms' => 1000,
            ]);
        });
    }

    private function endGame(): void
    {
        $this->tenant->asCurrent(fn () => $this->quiz->update(['phase' => QuizPhase::Ended, 'ended_at' => now()]));
    }

    private function open(string $query = '', ?string $device = null): TestResponse
    {
        $request = $device === null ? $this : $this->withCookie(QuizDeviceCookie::Name, $device);

        return $request->get($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz{$query}"));
    }

    public function test_rien_n_est_montre_avant_la_fin_du_jeu(): void
    {
        $this->open(device: $this->device)->assertOk()->assertInertia(fn ($page) => $page->where('history', null));
    }

    public function test_apres_la_fin_le_joueur_revoit_ses_gains_et_les_seules_questions_dont_la_reponse_a_ete_donnee(): void
    {
        $this->endGame();

        $this->open(device: $this->device)->assertOk()->assertInertia(fn ($page) => $page
            ->where('history.standings.0.rank', 1)
            ->where('history.standings.0.points', 1)
            ->where('history.podiums.0.entries.0.name', 'Kouame Aya')
            ->has('history.questions', 1)
            ->where('history.questions.0.question.position', 1)
            ->where('history.questions.0.answered', true)
            ->has('history.questions.0.correctOptionIds', 1));
    }

    public function test_le_lien_du_billet_redonne_les_resultats_sans_le_cookie(): void
    {
        $this->endGame();

        $this->open("?ticket={$this->ticket->id}&signature={$this->ticket->shareSignature()}")
            ->assertInertia(fn ($page) => $page->where('history.standings.0.rank', 1));
        $this->open("?ticket={$this->ticket->id}&signature=faux")
            ->assertInertia(fn ($page) => $page->where('history', null));
        $this->open()->assertInertia(fn ($page) => $page->where('history', null));
    }

    public function test_les_resultats_ne_sont_plus_montres_trois_heures_apres_la_fin(): void
    {
        $this->endGame();
        $shareUrl = $this->tenant->asCurrent(fn () => $this->ticket->load('registration.event')->shareUrl());
        $query = "?ticket={$this->ticket->id}&signature={$this->ticket->shareSignature()}";

        $this->travel(3)->hours();
        $this->open($query)->assertInertia(fn ($page) => $page->where('history.standings.0.rank', 1));

        $this->travel(1)->minutes();
        $this->open($query)->assertInertia(fn ($page) => $page->where('history', null));
        $this->open(device: $this->device)->assertInertia(fn ($page) => $page->where('history', null));
        $this->get((string) $shareUrl)->assertInertia(fn ($page) => $page->where('quizUrl', null));
    }

    public function test_le_billet_garde_un_acces_aux_resultats_apres_la_fin(): void
    {
        $this->endGame();
        $shareUrl = $this->tenant->asCurrent(fn () => $this->ticket->load('registration.event')->shareUrl());

        $this->get((string) $shareUrl)->assertInertia(fn ($page) => $page
            ->where('quizEnded', true)
            ->where('quizUrl', QuizDeviceCookie::path($this->event).'?ticket='.$this->ticket->id.'&signature='.$this->ticket->shareSignature()));
    }
}
