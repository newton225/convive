<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\EndFinishedQuizzes;
use App\Enums\AuditLogType;
use App\Enums\QuizPhase;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * La fin automatique (decision du 2026-12-08) : toutes les questions jouees et designees, et personne
 * n'a termine depuis 30 minutes, le serveur termine le jeu pour que les invites aient leurs resultats.
 */
class QuizAutoEndTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        EventBus::fake([QuizStateChanged::class]);
        $this->tenant = $this->quizTenant();
        $this->quiz = $this->quizFor($this->tenant, $this->quizEvent($this->tenant));
    }

    private function play(QuizPhase $phase, bool $allPlayed = true): void
    {
        $this->tenant->asCurrent(function () use ($phase, $allPlayed) {
            $round = QuizRound::factory()->create(['quiz_id' => $this->quiz->id]);
            $first = QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'position' => 1]);
            $first->update(['played_at' => now()]);

            if (! $allPlayed) {
                QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'position' => 2]);
            }

            $this->quiz->update(['phase' => $phase, 'current_question_id' => $first->id, 'started_at' => now()]);
        });
    }

    private function sweep(): QuizPhase
    {
        return $this->tenant->asCurrent(function () {
            app(EndFinishedQuizzes::class)->handle();

            return $this->quiz->fresh()->phase;
        });
    }

    public function test_un_jeu_fini_et_oublie_se_termine_apres_trente_minutes(): void
    {
        $this->play(QuizPhase::Drawn);

        $this->travel(29)->minutes();
        $this->assertSame(QuizPhase::Drawn, $this->sweep());

        $this->travel(2)->minutes();
        $this->assertSame(QuizPhase::Ended, $this->sweep());
        $this->tenant->asCurrent(function () {
            $this->assertNotNull($this->quiz->fresh()->ended_at);
            $this->assertSame(1, Activity::query()->where('description', AuditLogType::QuizEnded->value)->count());
        });
        EventBus::assertDispatched(QuizStateChanged::class);
    }

    public function test_un_jeu_auquel_il_reste_des_questions_ne_se_termine_jamais_seul(): void
    {
        $this->play(QuizPhase::Drawn, allPlayed: false);
        $this->travel(5)->hours();

        $this->assertSame(QuizPhase::Drawn, $this->sweep());
    }

    public function test_une_derniere_question_sans_gagnant_designe_n_est_pas_terminee_seule(): void
    {
        $this->play(QuizPhase::Revealed);
        $this->travel(5)->hours();

        $this->assertSame(QuizPhase::Revealed, $this->sweep());
    }
}
