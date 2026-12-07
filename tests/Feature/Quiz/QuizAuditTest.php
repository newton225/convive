<?php

namespace Tests\Feature\Quiz;

use App\Enums\AuditLogType;
use App\Models\Event;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * La preparation du jeu est tracee au journal (decision du 2026-12-07) : chaque reglage, manche,
 * question, import et changement de duree, avec l'acteur, l'evenement et ce qui a change.
 */
class QuizAuditTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    /**
     * @return array{0: Tenant, 1: User, 2: Event, 3: QuizRound}
     */
    private function scene(): array
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);
        $round = $tenant->asCurrent(fn () => QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Connaissance generale']));

        return [$tenant, $owner, $event, $round];
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(Tenant $tenant, AuditLogType $type): array
    {
        return $tenant->asCurrent(function () use ($type) {
            $entry = Activity::where('description', $type->value)->sole();

            return ['causer' => $entry->causer_id, 'subject' => $entry->subject_id, 'properties' => $entry->properties->toArray()];
        });
    }

    public function test_les_gestes_sur_les_manches_sont_traces(): void
    {
        [$tenant, $owner, $event, $round] = $this->scene();
        $this->actingAs($owner);

        $this->post(route('tenants.events.quiz.rounds.store', [$tenant, $event]), ['name' => 'Prophetes']);
        $this->put(route('tenants.events.quiz.rounds.update', [$tenant, $event, $round]), ['name' => 'Culture biblique']);
        $added = $tenant->asCurrent(fn () => QuizRound::where('name', 'Prophetes')->sole());
        $this->put(route('tenants.events.quiz.rounds.reorder', [$tenant, $event]), ['ids' => [$added->id, $round->id]]);
        $this->delete(route('tenants.events.quiz.rounds.destroy', [$tenant, $event, $added]));

        $created = $this->entry($tenant, AuditLogType::QuizRoundCreated);
        $this->assertSame($owner->id, $created['causer']);
        $this->assertSame($event->id, $created['subject']);
        $this->assertSame('Prophetes', $created['properties']['attributes']['name']);

        $renamed = $this->entry($tenant, AuditLogType::QuizRoundRenamed);
        $this->assertSame('Connaissance generale', $renamed['properties']['old']['name']);
        $this->assertSame('Culture biblique', $renamed['properties']['attributes']['name']);

        $reordered = $this->entry($tenant, AuditLogType::QuizRoundsReordered);
        $this->assertSame(['Prophetes', 'Culture biblique'], $reordered['properties']['attributes']['rounds']);

        $this->assertSame('Prophetes', $this->entry($tenant, AuditLogType::QuizRoundDeleted)['properties']['old']['name']);
    }

    public function test_les_gestes_sur_les_questions_sont_traces_avec_l_avant_et_l_apres(): void
    {
        [$tenant, $owner, $event, $round] = $this->scene();
        $this->actingAs($owner);
        $question = [
            'type' => 'single',
            'prompt' => 'Quel prophete a confronte le roi David ?',
            'duration_seconds' => 20,
            'options' => [
                ['text' => 'Samuel', 'is_correct' => false],
                ['text' => 'Nathan', 'is_correct' => true],
            ],
        ];

        $this->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $round]), $question);
        $saved = $tenant->asCurrent(fn () => QuizQuestion::sole());
        $this->put(route('tenants.events.quiz.questions.update', [$tenant, $event, $saved]), [...$question, 'duration_seconds' => 45]);
        $this->delete(route('tenants.events.quiz.questions.destroy', [$tenant, $event, $saved]));

        $created = $this->entry($tenant, AuditLogType::QuizQuestionCreated)['properties']['attributes'];
        $this->assertSame('Quel prophete a confronte le roi David ?', $created['prompt']);
        $this->assertSame('Connaissance generale', $created['round']);
        $this->assertSame(['B'], $created['correct']);

        $updated = $this->entry($tenant, AuditLogType::QuizQuestionUpdated)['properties'];
        $this->assertSame(20, $updated['old']['duration_seconds']);
        $this->assertSame(45, $updated['attributes']['duration_seconds']);

        $this->assertSame('Quel prophete a confronte le roi David ?', $this->entry($tenant, AuditLogType::QuizQuestionDeleted)['properties']['old']['prompt']);
    }

    public function test_l_import_la_duree_et_le_reglage_sont_traces(): void
    {
        [$tenant, $owner, $event] = $this->scene();
        $this->actingAs($owner);
        $text = "Culture\n1. Capitale politique ?\nA. Abidjan\nB. Yamoussoukro*\n2. Plus grand port ?\nA. Abidjan*\nB. Bouake\n";

        $this->post(route('tenants.events.quiz.import.confirm', [$tenant, $event]), ['text' => $text]);
        $this->put(route('tenants.events.quiz.durations', [$tenant, $event]), ['duration_seconds' => 30]);
        $this->put(route('tenants.events.quiz.settings', [$tenant, $event]), ['requires_arrival' => false]);

        $imported = $this->entry($tenant, AuditLogType::QuizQuestionsImported)['properties']['attributes'];
        $this->assertSame(2, $imported['count']);
        $this->assertSame(['Culture'], $imported['rounds']);

        $durations = $this->entry($tenant, AuditLogType::QuizDurationsUpdated)['properties']['attributes'];
        $this->assertSame(30, $durations['duration_seconds']);
        $this->assertSame(2, $durations['count']);

        $settings = $this->entry($tenant, AuditLogType::QuizSettingsUpdated)['properties'];
        $this->assertTrue($settings['old']['requires_arrival']);
        $this->assertFalse($settings['attributes']['requires_arrival']);
    }
}
