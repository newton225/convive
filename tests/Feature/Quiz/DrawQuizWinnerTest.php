<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\DrawQuizWinner;
use App\Actions\Quiz\HostQuiz;
use App\Enums\AuditLogType;
use App\Enums\RegistrationStatus;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizDraw;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Registration;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Quiz\QuizStatePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Le tirage d'une question (spec, « Regles du jeu ») : parmi les justes, un seul gagnant, personne
 * quand aucune reponse n'est juste, et un seul tirage par question.
 */
class DrawQuizWinnerTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class]);
    }

    /**
     * A game with two single choice questions and five players : three answer the first one right,
     * two wrong. The first question is revealed.
     *
     * @return array{tenant: Tenant, owner: User, quiz: Quiz, right: array<int, QuizPlayer>, wrong: array<int, QuizPlayer>, first: QuizQuestion, second: QuizQuestion}
     */
    private function revealedGame(int $rightCount = 3): array
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);
        $tickets = array_map(fn (int $index) => $this->quizTicket($tenant, $event, name: "Invite {$index}"), range(1, $rightCount + 2));

        return $tenant->asCurrent(function () use ($tenant, $owner, $quiz, $tickets, $rightCount) {
            $round = QuizRound::factory()->create(['quiz_id' => $quiz->id]);
            $first = QuizQuestion::factory()->single('C')->create(['quiz_round_id' => $round->id, 'position' => 1]);
            $second = QuizQuestion::factory()->single('A')->create(['quiz_round_id' => $round->id, 'position' => 2]);
            $players = array_map(fn ($ticket) => QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $quiz->id]), $tickets);

            app(HostQuiz::class)->openNext($quiz, $owner);

            foreach ($players as $index => $player) {
                QuizAnswer::factory()->create([
                    'quiz_player_id' => $player->id,
                    'quiz_question_id' => $first->id,
                    'is_correct' => $index < $rightCount,
                ]);
            }

            $this->travel(25)->seconds();
            app(HostQuiz::class)->reveal($quiz, $owner);

            return [
                'tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz, 'first' => $first, 'second' => $second,
                'right' => array_slice($players, 0, $rightCount), 'wrong' => array_slice($players, $rightCount),
            ];
        });
    }

    public function test_le_gagnant_est_pris_parmi_les_reponses_justes(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz, 'right' => $right] = $this->revealedGame();
        $rightIds = array_map(fn (QuizPlayer $player) => $player->id, $right);

        $tenant->asCurrent(function () use ($quiz, $owner, $rightIds) {
            for ($round = 0; $round < 20; $round++) {
                DB::beginTransaction();
                $draw = app(DrawQuizWinner::class)->handle($quiz, $owner);
                $this->assertContains($draw->winner_player_id, $rightIds);
                $this->assertSame(3, $draw->eligible_count);
                DB::rollBack();
                $quiz->refresh();
            }
        });
    }

    public function test_une_seule_bonne_reponse_gagne_et_l_etat_le_dit_pour_ne_pas_parler_de_tirage(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz, 'right' => $right] = $this->revealedGame(rightCount: 1);

        $tenant->asCurrent(function () use ($quiz, $owner, $right) {
            $this->assertNull(QuizStatePresenter::forScreen($quiz)['eligibleCount'], 'Avant la designation, rien a dire.');

            $draw = app(DrawQuizWinner::class)->handle($quiz, $owner);
            $state = QuizStatePresenter::forScreen($quiz);

            $this->assertSame($right[0]->id, $draw->winner_player_id);
            $this->assertSame(1, $state['eligibleCount']);
            $this->assertSame('Invite 1', $state['winner']['name']);
        });
    }

    public function test_plusieurs_bonnes_reponses_sont_annoncees_comme_un_tirage(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz] = $this->revealedGame();

        $tenant->asCurrent(function () use ($quiz, $owner) {
            app(DrawQuizWinner::class)->handle($quiz, $owner);

            $this->assertSame(3, QuizStatePresenter::forScreen($quiz)['eligibleCount']);
        });
    }

    public function test_personne_de_juste_donne_un_tirage_sans_gagnant(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz] = $this->revealedGame(rightCount: 0);

        $tenant->asCurrent(function () use ($quiz, $owner) {
            $draw = app(DrawQuizWinner::class)->handle($quiz, $owner);

            $this->assertNull($draw->winner_player_id);
            $this->assertSame(0, $draw->eligible_count);
            $this->assertSame(1, QuizDraw::count(), 'Aucun lot reporte : un seul tirage, sans gagnant.');
        });
    }

    public function test_un_gagnant_precedent_peut_gagner_de_nouveau(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz, 'right' => $right, 'second' => $second] = $this->revealedGame(rightCount: 1);

        $tenant->asCurrent(function () use ($quiz, $owner, $right, $second) {
            $this->assertSame($right[0]->id, app(DrawQuizWinner::class)->handle($quiz, $owner)->winner_player_id);

            app(HostQuiz::class)->openNext($quiz, $owner);
            QuizAnswer::factory()->correct()->create(['quiz_player_id' => $right[0]->id, 'quiz_question_id' => $second->id]);
            $this->travel(25)->seconds();
            app(HostQuiz::class)->reveal($quiz, $owner);

            $this->assertSame($right[0]->id, app(DrawQuizWinner::class)->handle($quiz, $owner)->winner_player_id);
        });
    }

    public function test_un_second_tirage_sur_la_meme_question_est_refuse(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz] = $this->revealedGame();

        $tenant->asCurrent(function () use ($quiz, $owner) {
            app(DrawQuizWinner::class)->handle($quiz, $owner);

            try {
                app(DrawQuizWinner::class)->handle($quiz, $owner);
                $this->fail('Un second tirage a ete accepte.');
            } catch (ValidationException) {
                $this->assertSame(1, QuizDraw::count());
            }
        });
    }

    public function test_un_joueur_dont_l_inscription_est_annulee_n_est_pas_tire(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz, 'right' => $right] = $this->revealedGame(rightCount: 1);

        $tenant->asCurrent(function () use ($quiz, $owner, $right) {
            Registration::findOrFail($right[0]->ticket->registration_id)->update(['status' => RegistrationStatus::Cancelled]);

            $draw = app(DrawQuizWinner::class)->handle($quiz, $owner);

            $this->assertNull($draw->winner_player_id);
            $this->assertSame(0, $draw->eligible_count);
        });
    }

    public function test_tirer_avant_la_revelation_est_refuse(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);

        $this->expectException(ValidationException::class);

        $tenant->asCurrent(function () use ($quiz, $owner) {
            QuizQuestion::factory()->single()->create(['quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $quiz->id])->id]);
            app(HostQuiz::class)->openNext($quiz, $owner);
            app(DrawQuizWinner::class)->handle($quiz, $owner);
        });
    }

    public function test_le_tirage_est_journalise(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'quiz' => $quiz] = $this->revealedGame();

        $tenant->asCurrent(function () use ($quiz, $owner) {
            $draw = app(DrawQuizWinner::class)->handle($quiz, $owner);
            $entry = Activity::where('description', AuditLogType::QuizWinnerDrawn->value)->sole();

            $this->assertSame($owner->id, (int) $entry->causer_id);
            $this->assertSame(3, $entry->properties['attributes']['eligible_count']);
            $this->assertSame($draw->winner_player_id, $entry->properties['attributes']['winner_player_id']);
        });
    }
}
