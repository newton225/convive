<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\HostQuiz;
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
use Tests\TestCase;

/**
 * L'ordre aleatoire par manche (decision du 2026-12-08) : les manches gardent leur ordre, chaque
 * question est posee une fois, et la numerotation suit l'ordre joue. Fige des la premiere question.
 */
class QuizShuffleTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Event $event;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class]);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->tenant = $this->quizTenant($this->owner);
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);

        $this->tenant->asCurrent(function () {
            foreach ([1 => 'Premiere', 2 => 'Seconde'] as $position => $name) {
                $round = QuizRound::factory()->create(['quiz_id' => $this->quiz->id, 'position' => $position, 'name' => $name]);

                foreach (range(1, 4) as $number) {
                    QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'position' => $number, 'prompt' => "{$name} {$number} ?"]);
                }
            }
        });
    }

    /**
     * @return array{prompts: array<int, string>, positions: array<int, int>}
     */
    private function playAll(): array
    {
        return $this->tenant->asCurrent(function () {
            $prompts = [];
            $positions = [];

            foreach (range(1, 8) as $turn) {
                $prompts[] = app(HostQuiz::class)->openNext($this->quiz, $this->owner)->prompt;
                $positions[] = QuizStatePresenter::forScreen($this->quiz)['question']['position'];
                // Hors du deroulement normal : seul l'ordre des questions est teste ici.
                $this->quiz->update(['phase' => 'idle']);
                $this->travel(30)->seconds();
            }

            return ['prompts' => $prompts, 'positions' => $positions];
        });
    }

    public function test_sans_le_reglage_les_questions_suivent_l_ordre_saisi(): void
    {
        $played = $this->playAll();

        $this->assertSame('Premiere 1 ?', $played['prompts'][0]);
        $this->assertSame('Seconde 4 ?', $played['prompts'][7]);
    }

    public function test_melangees_les_manches_gardent_leur_ordre_et_la_numerotation_suit_le_jeu(): void
    {
        $this->tenant->asCurrent(fn () => $this->quiz->update(['shuffle_questions' => true]));
        $orders = [];

        foreach (range(1, 6) as $attempt) {
            $this->tenant->asCurrent(function () {
                QuizQuestion::query()->update(['played_at' => null]);
                $this->quiz->update(['phase' => 'idle', 'current_question_id' => null]);
            });
            $played = $this->playAll();

            $this->assertSame(range(1, 8), $played['positions']);
            $this->assertCount(8, array_unique($played['prompts']));

            foreach ($played['prompts'] as $index => $prompt) {
                $this->assertStringStartsWith($index < 4 ? 'Premiere' : 'Seconde', $prompt);
            }

            $orders[] = implode('|', $played['prompts']);
        }

        // Six parties identiques par hasard : une chance sur 576 puissance 5.
        $this->assertGreaterThan(1, count(array_unique($orders)));
    }

    public function test_le_reglage_se_fige_des_la_premiere_question(): void
    {
        $url = route('tenants.events.quiz.settings', [$this->tenant, $this->event]);

        $this->actingAs($this->owner)->put($url, ['shuffle_questions' => true])->assertSessionHasNoErrors();
        $this->tenant->asCurrent(function () {
            $this->assertTrue($this->quiz->fresh()->shuffle_questions);
            app(HostQuiz::class)->openNext($this->quiz, $this->owner);
        });

        $this->actingAs($this->owner)->put($url, ['shuffle_questions' => false])->assertSessionHasErrors('shuffle_questions');
        $this->actingAs($this->owner)->put($url, ['requires_arrival' => false])->assertSessionHasNoErrors();
        $this->tenant->asCurrent(fn () => $this->assertTrue($this->quiz->fresh()->shuffle_questions));
    }

    public function test_la_partie_d_essai_suit_le_reglage_du_vrai_jeu(): void
    {
        $this->tenant->asCurrent(fn () => $this->quiz->update(['shuffle_questions' => true]));

        $this->actingAs($this->owner)
            ->post(route('tenants.events.quiz.rehearsal.store', [$this->tenant, $this->event]), ['source' => 'demo'])
            ->assertSessionHasNoErrors();

        $this->tenant->asCurrent(fn () => $this->assertTrue(Quiz::rehearsalOf($this->event)?->shuffle_questions));
    }
}
