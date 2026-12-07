<?php

namespace Tests\Feature\Quiz;

use App\Enums\TenantPermission;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L'editeur du jeu de questions : manches, questions et leurs regles (spec, « Ecrans du
 * back-office »), et l'autorisation de chaque route.
 */
class QuizEditorTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    /**
     * @return array{tenant: Tenant, owner: User, event: Event, quiz: Quiz, round: QuizRound}
     */
    private function editorScene(): array
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $quiz = $this->quizFor($tenant, $event);
        $round = $tenant->asCurrent(fn () => QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Connaissance generale']));

        return compact('tenant', 'owner', 'event', 'quiz', 'round');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function question(array $overrides = []): array
    {
        return array_merge([
            'type' => 'single',
            'prompt' => 'Quel prophete a confronte le roi David ?',
            'duration_seconds' => 20,
            'options' => [
                ['text' => 'Samuel', 'is_correct' => false],
                ['text' => 'Elie', 'is_correct' => false],
                ['text' => 'Nathan', 'is_correct' => true],
                ['text' => 'Gad', 'is_correct' => false],
            ],
        ], $overrides);
    }

    public function test_le_proprietaire_ouvre_l_editeur(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event] = $this->editorScene();

        $this->actingAs($owner)
            ->get(route('tenants.events.quiz.show', [$tenant, $event]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('events/quiz')
                ->where('quiz.requiresArrival', true)
                ->has('quiz.rounds', 1));
    }

    public function test_la_premiere_visite_cree_le_jeu_au_repos(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->get(route('tenants.events.quiz.show', [$tenant, $event]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('quiz.phase', 'idle')
                ->where('quiz.requiresArrival', true)
                ->has('quiz.rounds', 0));
    }

    public function test_un_membre_sans_permission_du_jeu_recoit_403(): void
    {
        ['tenant' => $tenant, 'event' => $event] = $this->editorScene();
        $reader = $this->quizMember($tenant, [TenantPermission::EventsView]);

        $this->actingAs($reader)->get(route('tenants.events.quiz.show', [$tenant, $event]))->assertForbidden();
    }

    public function test_une_organisation_tierce_recoit_404(): void
    {
        ['tenant' => $tenant, 'event' => $event] = $this->editorScene();
        $stranger = User::factory()->withTwoFactor()->create();

        $this->actingAs($stranger)->get(route('tenants.events.quiz.show', [$tenant, $event]))->assertNotFound();
    }

    public function test_l_animateur_voit_l_editeur_mais_n_ecrit_pas(): void
    {
        ['tenant' => $tenant, 'event' => $event, 'round' => $round] = $this->editorScene();
        $host = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);

        $this->actingAs($host)->get(route('tenants.events.quiz.show', [$tenant, $event]))->assertOk();
        $this->actingAs($host)
            ->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $round]), $this->question())
            ->assertForbidden();
    }

    public function test_une_question_a_choix_unique_s_enregistre_avec_ses_propositions(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $round]), $this->question())
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(function () {
            $question = QuizQuestion::with('options')->sole();
            $this->assertSame(['A', 'B', 'C', 'D'], $question->options->pluck('label')->all());
            $this->assertSame([$question->options[2]->id], $question->correctOptionIds());
        });
    }

    public function test_un_vrai_ou_faux_recoit_ses_deux_options_du_serveur(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();

        $this->actingAs($owner)->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $round]), $this->question([
            'type' => 'true_false',
            'options' => [['text' => null, 'is_correct' => false], ['text' => null, 'is_correct' => true]],
        ]))->assertSessionHasNoErrors();

        $tenant->asCurrent(fn () => $this->assertSame(
            ['Vrai', 'Faux'],
            QuizQuestion::with('options')->sole()->options->pluck('text')->all(),
        ));
    }

    public function test_un_choix_unique_exige_exactement_une_bonne_reponse(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();
        $url = route('tenants.events.quiz.questions.store', [$tenant, $event, $round]);

        $this->actingAs($owner)->post($url, $this->question(['options' => [
            ['text' => 'Un', 'is_correct' => true], ['text' => 'Deux', 'is_correct' => true],
        ]]))->assertSessionHasErrors('options');

        $this->actingAs($owner)->post($url, $this->question(['options' => [
            ['text' => 'Un', 'is_correct' => false], ['text' => 'Deux', 'is_correct' => false],
        ]]))->assertSessionHasErrors('options');
    }

    public function test_un_choix_multiple_exige_au_moins_une_bonne_reponse(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();
        $url = route('tenants.events.quiz.questions.store', [$tenant, $event, $round]);

        $this->actingAs($owner)->post($url, $this->question(['type' => 'multiple', 'options' => [
            ['text' => 'Un', 'is_correct' => false], ['text' => 'Deux', 'is_correct' => false],
        ]]))->assertSessionHasErrors('options');

        $this->actingAs($owner)->post($url, $this->question(['type' => 'multiple', 'options' => [
            ['text' => 'Un', 'is_correct' => true], ['text' => 'Deux', 'is_correct' => true],
        ]]))->assertSessionHasNoErrors();
    }

    public function test_une_question_deja_dans_le_jeu_est_refusee_meme_ecrite_autrement(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz, 'round' => $round] = $this->editorScene();
        $other = $tenant->asCurrent(fn () => QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Autre manche', 'position' => 2]));

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $round]), $this->question())
            ->assertSessionHasNoErrors();
        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $other]), $this->question(['prompt' => '  QUEL prophète a confronté le roi David  ?']))
            ->assertSessionHasErrors('prompt');

        $tenant->asCurrent(fn () => $this->assertSame(1, QuizQuestion::count()));
    }

    public function test_modifier_une_question_sans_changer_son_enonce_reste_possible(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();
        $this->actingAs($owner)->post(route('tenants.events.quiz.questions.store', [$tenant, $event, $round]), $this->question());
        $question = $tenant->asCurrent(fn () => QuizQuestion::first());

        $this->actingAs($owner)
            ->put(route('tenants.events.quiz.questions.update', [$tenant, $event, $question]), $this->question(['duration_seconds' => 30]))
            ->assertSessionHasNoErrors();
    }

    public function test_la_duree_se_change_pour_toutes_les_questions_non_jouees(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz, 'round' => $round] = $this->editorScene();
        [$open, $other, $played] = $tenant->asCurrent(function () use ($quiz, $round) {
            $second = QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Deuxieme', 'position' => 2]);

            return [
                QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'duration_seconds' => 20]),
                QuizQuestion::factory()->single()->create(['quiz_round_id' => $second->id, 'duration_seconds' => 20]),
                QuizQuestion::factory()->single()->played()->create(['quiz_round_id' => $second->id, 'duration_seconds' => 20]),
            ];
        });

        $this->actingAs($owner)
            ->put(route('tenants.events.quiz.durations', [$tenant, $event]), ['duration_seconds' => 45])
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(function () use ($open, $other, $played) {
            $this->assertSame(45, $open->fresh()->duration_seconds);
            $this->assertSame(45, $other->fresh()->duration_seconds);
            $this->assertSame(20, $played->fresh()->duration_seconds);
        });
    }

    public function test_la_duree_se_change_pour_les_questions_cochees_de_plusieurs_manches(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz, 'round' => $round] = $this->editorScene();
        [$first, $second, $untouched, $played] = $tenant->asCurrent(function () use ($quiz, $round) {
            $other = QuizRound::factory()->create(['quiz_id' => $quiz->id, 'name' => 'Deuxieme', 'position' => 2]);

            return [
                QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'duration_seconds' => 20]),
                QuizQuestion::factory()->single()->create(['quiz_round_id' => $other->id, 'duration_seconds' => 20]),
                QuizQuestion::factory()->single()->create(['quiz_round_id' => $other->id, 'duration_seconds' => 20]),
                QuizQuestion::factory()->single()->played()->create(['quiz_round_id' => $other->id, 'duration_seconds' => 20]),
            ];
        });

        $this->actingAs($owner)
            ->put(route('tenants.events.quiz.durations', [$tenant, $event]), [
                'duration_seconds' => 30,
                'question_ids' => [$first->id, $second->id, $played->id],
            ])
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(function () use ($first, $second, $untouched, $played) {
            $this->assertSame(30, $first->fresh()->duration_seconds);
            $this->assertSame(30, $second->fresh()->duration_seconds);
            $this->assertSame(20, $untouched->fresh()->duration_seconds);
            $this->assertSame(20, $played->fresh()->duration_seconds);
        });
    }

    public function test_la_duree_en_masse_est_bornee_et_reservee_a_qui_prepare(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event] = $this->editorScene();
        $other = $this->quizEvent($tenant);
        $foreign = $tenant->asCurrent(function () use ($tenant, $other) {
            $round = QuizRound::factory()->create(['quiz_id' => $this->quizFor($tenant, $other)->id]);

            return QuizQuestion::factory()->single()->create(['quiz_round_id' => $round->id, 'duration_seconds' => 20]);
        });
        $host = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $url = route('tenants.events.quiz.durations', [$tenant, $event]);

        $this->actingAs($owner)->put($url, ['duration_seconds' => 4])->assertSessionHasErrors('duration_seconds');
        $this->actingAs($owner)->put($url, ['duration_seconds' => 121])->assertSessionHasErrors('duration_seconds');
        $this->actingAs($owner)->put($url, ['duration_seconds' => 30, 'question_ids' => [$foreign->id]])->assertSessionHasErrors('question_ids');
        $tenant->asCurrent(fn () => $this->assertSame(20, $foreign->fresh()->duration_seconds));
        $this->actingAs($host)->put($url, ['duration_seconds' => 30])->assertForbidden();
    }

    public function test_la_duree_est_bornee_de_5_a_120_secondes(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();
        $url = route('tenants.events.quiz.questions.store', [$tenant, $event, $round]);

        $this->actingAs($owner)->post($url, $this->question(['duration_seconds' => 4]))->assertSessionHasErrors('duration_seconds');
        $this->actingAs($owner)->post($url, $this->question(['duration_seconds' => 121]))->assertSessionHasErrors('duration_seconds');
        $this->actingAs($owner)->post($url, $this->question(['duration_seconds' => 120]))->assertSessionHasNoErrors();
    }

    public function test_une_question_deja_jouee_ne_se_modifie_ni_ne_se_supprime(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'round' => $round] = $this->editorScene();
        $question = $tenant->asCurrent(fn () => QuizQuestion::factory()->single()->played()->create(['quiz_round_id' => $round->id]));

        $this->actingAs($owner)
            ->put(route('tenants.events.quiz.questions.update', [$tenant, $event, $question]), $this->question(['prompt' => 'Autre enonce']))
            ->assertSessionHasErrors('question');

        $this->actingAs($owner)
            ->delete(route('tenants.events.quiz.questions.destroy', [$tenant, $event, $question]))
            ->assertSessionHasErrors('question');

        $this->actingAs($owner)
            ->delete(route('tenants.events.quiz.rounds.destroy', [$tenant, $event, $round]))
            ->assertSessionHasErrors('round');

        $tenant->asCurrent(fn () => $this->assertSame('Quel prophete a confronte le roi David ?', $question->fresh()->prompt));
    }

    public function test_une_question_d_un_autre_evenement_recoit_404(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event] = $this->editorScene();
        $other = $this->quizEvent($tenant);
        $otherQuiz = $this->quizFor($tenant, $other);
        $question = $tenant->asCurrent(fn () => QuizQuestion::factory()->single()->create([
            'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $otherQuiz->id])->id,
        ]));

        $this->actingAs($owner)
            ->delete(route('tenants.events.quiz.questions.destroy', [$tenant, $event, $question]))
            ->assertNotFound();
    }

    public function test_les_manches_se_reordonnent(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz, 'round' => $first] = $this->editorScene();
        $second = $tenant->asCurrent(fn () => QuizRound::factory()->create(['quiz_id' => $quiz->id, 'position' => 2]));

        $this->actingAs($owner)
            ->put(route('tenants.events.quiz.rounds.reorder', [$tenant, $event]), ['ids' => [$second->id, $first->id]])
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(fn () => $this->assertSame(
            [$second->id, $first->id],
            $quiz->rounds()->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ));
    }

    public function test_le_reglage_d_arrivee_se_leve(): void
    {
        ['tenant' => $tenant, 'owner' => $owner, 'event' => $event, 'quiz' => $quiz] = $this->editorScene();

        $this->actingAs($owner)
            ->put(route('tenants.events.quiz.settings', [$tenant, $event]), ['requires_arrival' => false])
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(fn () => $this->assertFalse($quiz->fresh()->requires_arrival));
    }
}
