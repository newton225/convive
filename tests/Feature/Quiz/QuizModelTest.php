<?php

namespace Tests\Feature\Quiz;

use App\Enums\StarterProfile;
use App\Enums\TenantPermission;
use App\Models\Profile;
use App\Models\QuizAnswer;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Registration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Les regles du jeu portees par la base (spec du jeu de questions) : un billet joue une fois, un
 * joueur repond une fois par question, une question n'a qu'un tirage. Et la permission d'animer
 * donnee d'office a l'Hotesse (decision du 2026-12-06).
 */
class QuizModelTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    public function test_un_billet_ne_joue_qu_une_fois_par_jeu(): void
    {
        $tenant = $this->quizTenant();
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);
        $ticket = $this->quizTicket($tenant, $event);

        $this->expectException(UniqueConstraintViolationException::class);

        $tenant->asCurrent(function () use ($quiz, $ticket) {
            QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $quiz->id]);
            QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $quiz->id]);
        });
    }

    public function test_un_joueur_ne_repond_qu_une_fois_par_question(): void
    {
        $tenant = $this->quizTenant();

        $this->expectException(UniqueConstraintViolationException::class);

        $tenant->asCurrent(function () {
            $answer = QuizAnswer::factory()->create();
            QuizAnswer::factory()->create([
                'quiz_player_id' => $answer->quiz_player_id,
                'quiz_question_id' => $answer->quiz_question_id,
            ]);
        });
    }

    public function test_une_place_de_podium_n_est_prise_qu_une_fois(): void
    {
        $tenant = $this->quizTenant();

        $this->expectException(UniqueConstraintViolationException::class);

        $tenant->asCurrent(function () {
            $round = QuizRound::factory()->create();
            $award = [
                'quiz_id' => $round->quiz_id,
                'quiz_round_id' => $round->id,
                'scope' => QuizAward::scopeForRound($round->id),
                'rank' => 1,
                'points' => 1,
                'total_ms' => 1,
            ];
            QuizAward::create($award);
            QuizAward::create($award);
        });
    }

    public function test_le_profil_hotesse_porte_quiz_host(): void
    {
        $values = StarterProfile::Host->permissionValues();

        $this->assertContains('quiz.host', $values);
        $this->assertNotContains('quiz.manage', $values);
    }

    public function test_la_synchronisation_donne_quiz_host_aux_hotesses_existantes(): void
    {
        $tenant = $this->quizTenant();

        // Simule une organisation ouverte avant l'arrivee du jeu de questions.
        $tenant->asCurrent(function () {
            Permission::whereIn('name', [TenantPermission::QuizHost->value, TenantPermission::QuizManage->value])->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $this->artisan('tenants:sync-permissions')->assertSuccessful();

        $tenant->asCurrent(function () {
            $host = Profile::where('starter', StarterProfile::Host->value)->firstOrFail();
            $this->assertTrue($host->hasPermissionTo(TenantPermission::QuizHost->value));
            $this->assertFalse($host->hasPermissionTo(TenantPermission::QuizManage->value));
        });
    }

    public function test_supprimer_une_inscription_supprime_ses_joueurs_et_reponses(): void
    {
        $tenant = $this->quizTenant();
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);
        $ticket = $this->quizTicket($tenant, $event);

        $tenant->asCurrent(function () use ($quiz, $ticket) {
            $round = QuizRound::factory()->create(['quiz_id' => $quiz->id]);
            $question = QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id]);
            $player = QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $quiz->id]);
            QuizAnswer::factory()->create(['quiz_player_id' => $player->id, 'quiz_question_id' => $question->id]);

            Registration::findOrFail($ticket->registration_id)->delete();

            $this->assertSame(0, QuizPlayer::count());
            $this->assertSame(0, QuizAnswer::count());
        });
    }
}
