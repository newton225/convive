<?php

namespace Tests\Feature\Quiz;

use App\Enums\EventStatus;
use App\Enums\QuizPhase;
use App\Enums\TenantPermission;
use App\Models\Event;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le mode jeu (decision du 2026-12-07) : une page sans menu ni chiffres pour lancer l'animation devant la
 * salle, sans faire passer a l'ecran le tableau de bord ou la liste des evenements.
 */
class QuizModeTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private function withQuestions(Tenant $tenant, Event $event, QuizPhase $phase = QuizPhase::Idle): void
    {
        $quiz = $this->quizFor($tenant, $event);

        $tenant->asCurrent(function () use ($quiz, $phase) {
            $quiz->update(['phase' => $phase]);
            $round = QuizRound::factory()->create(['quiz_id' => $quiz->id]);
            QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id]);
        });
    }

    public function test_ne_montre_que_les_jeux_prets_avec_le_minimum(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $ready = $this->quizEvent($tenant);
        $this->withQuestions($tenant, $ready);
        $empty = $this->quizEvent($tenant);
        $this->quizFor($tenant, $empty);
        $ended = $this->quizEvent($tenant);
        $this->withQuestions($tenant, $ended, QuizPhase::Ended);
        $closed = $this->quizEvent($tenant);
        $this->withQuestions($tenant, $closed);
        $tenant->asCurrent(fn () => $closed->forceFill(['status' => EventStatus::Closed])->save());
        $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->get(route('tenants.quiz-mode', $tenant))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('quiz-mode')
                ->has('games', 1)
                ->where('games.0.eventId', $ready->id)
                ->where('games.0.name', $ready->name)
                ->has('games.0', fn ($game) => $game
                    ->hasAll(['eventId', 'name', 'startsAt', 'questionCount', 'started'])
                    ->etc()
                    ->missing('pricePerPerson')
                    ->missing('collected')));
    }

    public function test_autorisations_du_mode_jeu(): void
    {
        $tenant = $this->quizTenant();
        $host = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $preparer = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizManage]);
        $stranger = User::factory()->withTwoFactor()->create();

        $this->actingAs($host)->get(route('tenants.quiz-mode', $tenant))->assertOk();
        $this->actingAs($preparer)->get(route('tenants.quiz-mode', $tenant))->assertForbidden();
        $this->actingAs($stranger)->get(route('tenants.quiz-mode', $tenant))->assertNotFound();
    }
}
