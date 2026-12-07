<?php

namespace Tests\Feature\Quiz;

use App\Enums\AuditLogType;
use App\Enums\EventStatus;
use App\Enums\TenantPermission;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Copier les questions d'un jeu dans celui d'un autre evenement (decision du 2026-12-07) : chaque
 * evenement garde son propre jeu, ses gagnants et son journal ; la copie suit les regles de l'import.
 */
class QuizCopyTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    /**
     * @return array{0: Tenant, 1: User, 2: Event, 3: Event}
     */
    private function scene(): array
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $source = $this->quizEvent($tenant);
        $target = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $source);

        $tenant->asCurrent(function () use ($quiz) {
            $first = QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Prophetes', 'position' => 1]);
            $second = QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Apotres', 'position' => 2]);
            QuizQuestion::factory()->single('C')->played()->create(['quiz_round_id' => $first->id, 'position' => 1, 'prompt' => 'Qui a confronte David ?', 'duration_seconds' => 30]);
            QuizQuestion::factory()->single('B')->create(['quiz_round_id' => $first->id, 'position' => 2, 'prompt' => 'Qui a oint Saul ?']);
            QuizQuestion::factory()->single('A')->create(['quiz_round_id' => $second->id, 'position' => 1, 'prompt' => 'Qui a remplace Judas ?']);
        });

        return [$tenant, $owner, $source, $target];
    }

    public function test_les_questions_sont_copiees_a_neuf_dans_l_autre_evenement(): void
    {
        [$tenant, $owner, $source, $target] = $this->scene();

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.copy', [$tenant, $source]), ['target_event_id' => $target->id])
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(function () use ($source, $target) {
            $copied = Quiz::forEvent($target);
            $this->assertSame(['Prophetes', 'Apotres'], $copied->rounds()->pluck('name')->all());

            $questions = $copied->orderedQuestions();
            $this->assertSame(['Qui a confronte David ?', 'Qui a oint Saul ?', 'Qui a remplace Judas ?'], $questions->pluck('prompt')->all());
            $this->assertSame(30, $questions[0]->duration_seconds);
            $this->assertNull($questions[0]->played_at);
            $this->assertSame(['C'], $questions[0]->options->where('is_correct', true)->pluck('label')->values()->all());

            $this->assertSame(3, Quiz::forEvent($source)->questions()->count());
            $this->assertNotNull(Quiz::forEvent($source)->orderedQuestions()[0]->played_at);
        });
    }

    public function test_une_question_deja_dans_le_jeu_vise_fait_refuser_toute_la_copie(): void
    {
        [$tenant, $owner, $source, $target] = $this->scene();
        $tenant->asCurrent(function () use ($tenant, $target) {
            $round = QuizRound::factory()->create(['quiz_id' => $this->quizFor($tenant, $target)->id, 'name' => 'Deja la']);
            QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'prompt' => 'Qui a oint Saul ?']);
        });

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.copy', [$tenant, $source]), ['target_event_id' => $target->id])
            ->assertSessionHasErrors('target_event_id');

        $tenant->asCurrent(fn () => $this->assertSame(1, Quiz::forEvent($target)->questions()->count()));
    }

    public function test_la_copie_vise_un_autre_evenement_non_cloture_et_reste_reservee_a_qui_prepare(): void
    {
        [$tenant, $owner, $source, $target] = $this->scene();
        $closed = $this->quizEvent($tenant);
        $tenant->asCurrent(fn () => $closed->forceFill(['status' => EventStatus::Closed])->save());
        $host = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $url = route('tenants.events.quiz.copy', [$tenant, $source]);

        $this->actingAs($owner)->post($url, ['target_event_id' => $source->id])->assertSessionHasErrors('target_event_id');
        $this->actingAs($owner)->post($url, ['target_event_id' => $closed->id])->assertSessionHasErrors('target_event_id');
        $this->actingAs($owner)->post($url, ['target_event_id' => 999999])->assertSessionHasErrors('target_event_id');
        $this->actingAs($host)->post($url, ['target_event_id' => $target->id])->assertForbidden();
    }

    public function test_la_copie_est_tracee_dans_les_deux_evenements(): void
    {
        [$tenant, $owner, $source, $target] = $this->scene();

        $this->actingAs($owner)->post(route('tenants.events.quiz.copy', [$tenant, $source]), ['target_event_id' => $target->id]);

        $tenant->asCurrent(function () use ($owner, $source, $target) {
            $copied = Activity::where('description', AuditLogType::QuizQuestionsCopied->value)->sole();
            $this->assertSame($owner->id, $copied->causer_id);
            $this->assertSame($source->id, $copied->subject_id);
            $this->assertSame($target->name, $copied->properties['attributes']['to']);
            $this->assertSame(3, $copied->properties['attributes']['count']);

            $imported = Activity::where('description', AuditLogType::QuizQuestionsImported->value)->sole();
            $this->assertSame($target->id, $imported->subject_id);
            $this->assertSame('copy', $imported->properties['attributes']['source']);
            $this->assertSame($source->name, $imported->properties['attributes']['from']);
        });
    }

    public function test_la_page_du_jeu_propose_les_autres_evenements_non_clotures(): void
    {
        [$tenant, $owner, $source, $target] = $this->scene();
        $closed = $this->quizEvent($tenant);
        $tenant->asCurrent(fn () => $closed->forceFill(['status' => EventStatus::Closed])->save());

        $this->actingAs($owner)
            ->get(route('tenants.events.quiz.show', [$tenant, $source]))
            ->assertInertia(fn ($page) => $page
                ->has('copyTargets', 1)
                ->where('copyTargets.0.id', $target->id)
                ->where('copyTargets.0.name', $target->name));
    }
}
