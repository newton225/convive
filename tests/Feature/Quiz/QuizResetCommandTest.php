<?php

namespace Tests\Feature\Quiz;

use App\Enums\AuditLogType;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * La remise a zero d'un jeu apres des essais (decision du 2026-12-08) : commande lancee sur le serveur,
 * pour une organisation et un evenement precis. Les questions restent, tout ce qui a ete joue disparait.
 */
class QuizResetCommandTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private Event $event;

    private Quiz $quiz;

    private QuizQuestion $question;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class]);
        $this->tenant = $this->quizTenant();
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $ticket = $this->quizTicket($this->tenant, $this->event);

        $this->question = $this->tenant->asCurrent(function () use ($ticket) {
            $round = QuizRound::factory()->create(['quiz_id' => $this->quiz->id]);
            $question = QuizQuestion::factory()->single('C')->create(['quiz_round_id' => $round->id]);
            $question->update(['played_at' => now()]);

            $player = QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $this->quiz->id]);
            QuizAnswer::factory()->create(['quiz_player_id' => $player->id, 'quiz_question_id' => $question->id, 'is_correct' => true]);
            QuizAward::create([
                'quiz_id' => $this->quiz->id,
                'quiz_round_id' => $round->id,
                'scope' => QuizAward::scopeForRound($round->id),
                'rank' => 1,
                'quiz_player_id' => $player->id,
                'points' => 1,
                'total_ms' => 1000,
            ]);

            $this->quiz->update([
                'phase' => QuizPhase::Ended,
                'current_question_id' => $question->id,
                'started_at' => now(),
                'ended_at' => now(),
            ]);

            return $question;
        });
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function reset(array $options = []): int
    {
        return $this->artisan('convive:quiz-reset', ['tenant' => $this->tenant->slug, 'event' => $this->event->id] + $options)->run();
    }

    private function assertPlayed(int $count): void
    {
        $this->tenant->asCurrent(function () use ($count) {
            $this->assertSame($count, QuizPlayer::count());
            $this->assertSame($count, QuizAnswer::count());
            $this->assertSame($count, QuizAward::count());
        });
    }

    public function test_sans_force_la_commande_ne_fait_que_lister(): void
    {
        $this->assertSame(0, $this->reset());

        $this->assertPlayed(1);
        $this->tenant->asCurrent(fn () => $this->assertSame(QuizPhase::Ended, $this->quiz->fresh()->phase));
    }

    public function test_avec_force_le_jeu_repart_a_neuf_et_garde_ses_questions(): void
    {
        $this->assertSame(0, $this->reset(['--force' => true, '--no-interaction' => true]));

        $this->assertPlayed(0);
        $this->tenant->asCurrent(function () {
            $quiz = $this->quiz->fresh();
            $this->assertSame(QuizPhase::Idle, $quiz->phase);
            $this->assertNull($quiz->current_question_id);
            $this->assertNull($quiz->started_at);
            $this->assertNull($quiz->ended_at);
            $this->assertFalse($this->question->fresh()->isPlayed());
            $this->assertSame(1, $quiz->questions()->count());
            $this->assertSame(4, $this->question->fresh()->options()->count());
            $this->assertSame(1, Activity::query()->where('description', AuditLogType::QuizReset->value)->count());
        });
    }

    public function test_une_organisation_ou_un_evenement_inconnu_est_refuse(): void
    {
        $this->artisan('convive:quiz-reset', ['tenant' => 'inconnue', 'event' => $this->event->id, '--force' => true])->assertFailed();
        $this->artisan('convive:quiz-reset', ['tenant' => $this->tenant->slug, 'event' => 999999, '--force' => true])->assertFailed();

        $this->assertPlayed(1);
    }
}
