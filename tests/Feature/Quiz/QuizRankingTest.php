<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\HostQuiz;
use App\Actions\Quiz\SubmitQuizAnswer;
use App\Enums\AuditLogType;
use App\Enums\QuizPhase;
use App\Enums\RegistrationStatus;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizAward;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Quiz\QuizStatePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Le classement (decision du 2026-12-10) : un point par bonne reponse, a egalite le plus rapide sur
 * ses reponses justes, les trois premiers de chaque manche et du jeu entier.
 */
class QuizRankingTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Event $event;

    private Quiz $quiz;

    /** @var array<string, QuizPlayer> */
    private array $players = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        EventBus::fake([QuizStateChanged::class]);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->tenant = $this->quizTenant($this->owner);
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);

        $tickets = [];

        foreach (['Aya', 'Koffi', 'Mariam', 'Yao'] as $name) {
            $tickets[$name] = $this->quizTicket($this->tenant, $this->event, name: $name);
        }

        $this->tenant->asCurrent(function () use ($tickets) {
            // Manche 1 : deux questions ; manche 2 : une question. La bonne reponse est C.
            foreach ([1 => 2, 2 => 1] as $position => $count) {
                $round = QuizRound::factory()->create(['quiz_id' => $this->quiz->id, 'position' => $position, 'name' => "Manche {$position}"]);

                foreach (range(1, $count) as $number) {
                    QuizQuestion::factory()->single('C')->create(['quiz_round_id' => $round->id, 'position' => $number, 'prompt' => "Q{$position}{$number} ?"]);
                }
            }

            foreach ($tickets as $name => $ticket) {
                $this->players[$name] = QuizPlayer::factory()->forTicket($ticket)->create(['quiz_id' => $this->quiz->id]);
            }
        });
    }

    private function host(): HostQuiz
    {
        return app(HostQuiz::class);
    }

    /**
     * Open the next question, let each player answer after the given delay, then reveal.
     *
     * @param  array<string, array{0: bool, 1: int}>  $answers  right or wrong, milliseconds after opening
     */
    private function playQuestion(array $answers): void
    {
        $question = $this->host()->openNext($this->quiz, $this->owner)->load('options');
        $opened = now();

        uasort($answers, fn (array $one, array $other) => $one[1] <=> $other[1]);

        foreach ($answers as $name => [$right, $delay]) {
            $this->travelTo($opened->copy()->addMilliseconds($delay));
            $option = $question->options->firstWhere('is_correct', $right);
            app(SubmitQuizAnswer::class)->handle($this->players[$name], $question, [$option->id]);
        }

        $this->travelTo($opened->copy()->addSeconds($question->duration_seconds + 5));
        $this->host()->reveal($this->quiz, $this->owner);
    }

    /**
     * @return array<int, array{rank: int, name: string, points: int}>
     */
    private function podium(string $scope): array
    {
        return QuizAward::where('scope', $scope)->with('player.ticket.registration')->orderBy('rank')->get()
            ->map(fn (QuizAward $award) => ['rank' => $award->rank, 'name' => $award->player->displayName(), 'points' => $award->points])
            ->all();
    }

    private function firstRoundScope(): string
    {
        return 'round:'.QuizRound::where('position', 1)->value('id');
    }

    public function test_les_points_puis_la_rapidite_font_le_podium_de_la_manche(): void
    {
        $this->tenant->asCurrent(function () {
            $this->playQuestion(['Aya' => [true, 4_000], 'Koffi' => [true, 2_000], 'Mariam' => [true, 3_000], 'Yao' => [false, 500]]);
            $this->playQuestion(['Aya' => [true, 4_000], 'Koffi' => [false, 1_000], 'Mariam' => [true, 6_000], 'Yao' => [true, 900]]);
            $this->host()->showPodium($this->quiz, $this->owner);

            // Aya et Mariam a 2 points : Aya, 8 s au total, devance Mariam, 9 s. Yao devance Koffi a 1 point.
            $this->assertSame([
                ['rank' => 1, 'name' => 'Aya', 'points' => 2],
                ['rank' => 2, 'name' => 'Mariam', 'points' => 2],
                ['rank' => 3, 'name' => 'Yao', 'points' => 1],
            ], $this->podium($this->firstRoundScope()));
            $this->assertSame(QuizPhase::Podium, $this->quiz->fresh()->phase);
        });
    }

    public function test_le_podium_s_impose_entre_deux_manches_et_le_classement_general_a_la_fin(): void
    {
        $this->tenant->asCurrent(function () {
            $this->playQuestion(['Aya' => [true, 1_000], 'Koffi' => [true, 2_000]]);
            $this->assertSame('question', QuizStatePresenter::forScreen($this->quiz)['nextStep']);
            $this->assertRefused(fn () => $this->host()->showPodium($this->quiz, $this->owner));

            $this->playQuestion(['Aya' => [true, 1_000]]);
            $this->assertSame('podium', QuizStatePresenter::forScreen($this->quiz)['nextStep']);
            $this->assertRefused(fn () => $this->host()->openNext($this->quiz, $this->owner));

            $this->host()->showPodium($this->quiz, $this->owner);
            $this->assertRefused(fn () => $this->host()->showRanking($this->quiz, $this->owner));

            $this->playQuestion(['Koffi' => [true, 500], 'Mariam' => [true, 700]]);
            $this->host()->showPodium($this->quiz, $this->owner);
            $this->assertSame('ranking', QuizStatePresenter::forScreen($this->quiz)['nextStep']);
            $this->host()->showRanking($this->quiz, $this->owner);

            // Aya 2 points ; Koffi 2 points aussi, 2,5 s contre 2 s : Aya d'abord.
            $this->assertSame([
                ['rank' => 1, 'name' => 'Aya', 'points' => 2],
                ['rank' => 2, 'name' => 'Koffi', 'points' => 2],
                ['rank' => 3, 'name' => 'Mariam', 'points' => 1],
            ], $this->podium(QuizAward::General));
            $state = QuizStatePresenter::forScreen($this->quiz);
            $this->assertSame('ranking', $state['phase']);
            $this->assertNull($state['podiums'][0]['roundName']);
            $this->assertSame('end', $state['nextStep']);
        });
    }

    public function test_sans_bonne_reponse_le_podium_est_vide_et_rien_n_est_reporte(): void
    {
        $this->tenant->asCurrent(function () {
            $this->playQuestion(['Aya' => [false, 1_000]]);
            $this->playQuestion([]);
            $this->host()->showPodium($this->quiz, $this->owner);

            $this->assertSame([], $this->podium($this->firstRoundScope()));
            $this->assertSame([], QuizStatePresenter::forScreen($this->quiz)['podiums'][0]['entries']);
        });
    }

    public function test_une_inscription_annulee_ne_monte_pas_sur_le_podium(): void
    {
        $this->tenant->asCurrent(function () {
            $this->playQuestion(['Aya' => [true, 1_000], 'Koffi' => [true, 2_000]]);
            $this->playQuestion([]);
            $this->players['Aya']->ticket->registration->update(['status' => RegistrationStatus::Cancelled]);
            $this->host()->showPodium($this->quiz, $this->owner);

            $this->assertSame([['rank' => 1, 'name' => 'Koffi', 'points' => 1]], $this->podium($this->firstRoundScope()));
        });
    }

    public function test_terminer_avant_la_fin_etablit_les_podiums_des_questions_dont_la_reponse_a_ete_affichee(): void
    {
        $this->tenant->asCurrent(function () {
            $this->playQuestion(['Aya' => [true, 1_000]]);
            // Seconde question ouverte, repondue juste, mais jamais affichee : elle ne compte pas.
            $question = $this->host()->openNext($this->quiz, $this->owner)->load('options');
            app(SubmitQuizAnswer::class)->handle($this->players['Koffi'], $question, [$question->options->firstWhere('is_correct', true)->id]);

            $this->host()->end($this->quiz, $this->owner);

            $this->assertSame([['rank' => 1, 'name' => 'Aya', 'points' => 1]], $this->podium($this->firstRoundScope()));
            // Une seule manche jouee : pas de classement general a part.
            $this->assertSame([], $this->podium(QuizAward::General));
        });
    }

    public function test_un_podium_affiche_ne_bouge_plus_et_le_journal_le_garde(): void
    {
        $this->tenant->asCurrent(function () {
            $this->playQuestion(['Aya' => [true, 1_000], 'Koffi' => [true, 2_000]]);
            $this->playQuestion([]);
            $this->host()->showPodium($this->quiz, $this->owner);
            $before = $this->podium($this->firstRoundScope());

            $this->players['Aya']->ticket->registration->update(['status' => RegistrationStatus::Cancelled]);
            $this->host()->end($this->quiz, $this->owner);

            $this->assertSame($before, $this->podium($this->firstRoundScope()));
            $this->assertSame(1, Activity::query()->where('description', AuditLogType::QuizPodiumShown->value)->count());
        });
    }

    private function assertRefused(callable $gesture): void
    {
        try {
            $gesture();
            $this->fail('Le geste devait etre refuse.');
        } catch (ValidationException $refused) {
            $this->assertArrayHasKey('quiz', $refused->errors());
        }
    }
}
