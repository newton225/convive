<?php

namespace Tests\Feature\Quiz;

use App\Actions\Quiz\DrawQuizWinner;
use App\Actions\Quiz\HostQuiz;
use App\Enums\RegistrationStatus;
use App\Events\Quiz\QuizAnswerCountChanged;
use App\Events\Quiz\QuizStateChanged;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizPlayer;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\Registration;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Quiz\QuizDeviceCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Les reponses des invites (spec, « Reponses et tirage, cote serveur ») : l'heure du serveur fait
 * foi, deux secondes de tolerance, tout ou rien sur le choix multiple, une reponse par question.
 */
class SubmitQuizAnswerTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private Tenant $tenant;

    private Event $event;

    private Quiz $quiz;

    private User $owner;

    private Ticket $ticket;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        EventBus::fake([QuizStateChanged::class, QuizAnswerCountChanged::class]);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->tenant = $this->quizTenant($this->owner);
        $this->event = $this->quizEvent($this->tenant);
        $this->quiz = $this->quizFor($this->tenant, $this->event);
        $this->ticket = $this->quizTicket($this->tenant, $this->event);
        $this->device = bin2hex(random_bytes(32));

        $this->tenant->asCurrent(fn () => QuizPlayer::factory()->forTicket($this->ticket)->create([
            'quiz_id' => $this->quiz->id,
            'device_token_hash' => QuizPlayer::hashToken($this->device),
        ]));
    }

    private function openQuestion(QuizQuestion $question): QuizQuestion
    {
        return $this->tenant->asCurrent(function () use ($question) {
            app(HostQuiz::class)->openNext($this->quiz, $this->owner);

            return $question->fresh('options');
        });
    }

    private function single(): QuizQuestion
    {
        return $this->tenant->asCurrent(fn () => QuizQuestion::factory()->single('C')->create([
            'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $this->quiz->id])->id,
        ]));
    }

    private function multiple(): QuizQuestion
    {
        return $this->tenant->asCurrent(fn () => QuizQuestion::factory()->multiple(['B', 'C', 'D'])->create([
            'quiz_round_id' => QuizRound::factory()->create(['quiz_id' => $this->quiz->id])->id,
        ]));
    }

    /**
     * @param  array<int, string>  $labels
     * @return array<int, int>
     */
    private function ids(QuizQuestion $question, array $labels): array
    {
        return $question->options->whereIn('label', $labels)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * @param  array<int, int>  $optionIds
     */
    private function answer(QuizQuestion $question, array $optionIds, ?string $device = null): TestResponse
    {
        $request = $device === '' ? $this : $this->withCookie(QuizDeviceCookie::Name, $device ?? $this->device);

        return $request->post($this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz/answers"), [
            'question_id' => $question->id,
            'option_ids' => $optionIds,
        ]);
    }

    private function storedAnswer(QuizQuestion $question): ?QuizAnswer
    {
        return $this->tenant->asCurrent(fn () => QuizAnswer::where('quiz_question_id', $question->id)->first());
    }

    public function test_une_reponse_avant_la_cloture_est_acceptee(): void
    {
        $question = $this->openQuestion($this->single());

        $this->answer($question, $this->ids($question, ['C']))->assertSessionHasNoErrors();

        $this->assertTrue($this->storedAnswer($question)->is_correct);
        EventBus::assertDispatched(QuizAnswerCountChanged::class, fn (QuizAnswerCountChanged $sent) => $sent->count === 1);
    }

    public function test_une_reponse_dans_les_deux_secondes_de_tolerance_est_acceptee(): void
    {
        // Horloge figee : on vise la derniere seconde acceptee, le temps d'execution ne doit pas compter.
        $this->freezeSecond();
        $question = $this->openQuestion($this->single());
        $this->travel($question->duration_seconds + 2)->seconds();

        $this->answer($question, $this->ids($question, ['A']))->assertSessionHasNoErrors();

        $this->assertFalse($this->storedAnswer($question)->is_correct);
    }

    public function test_une_reponse_au_dela_est_refusee(): void
    {
        $question = $this->openQuestion($this->single());
        $this->travel($question->duration_seconds + 3)->seconds();

        $this->answer($question, $this->ids($question, ['C']))->assertSessionHasErrors('answer');

        $this->assertNull($this->storedAnswer($question));
    }

    public function test_choix_multiple_la_combinaison_exacte_est_juste(): void
    {
        $question = $this->openQuestion($this->multiple());

        $this->answer($question, $this->ids($question, ['D', 'B', 'C']))->assertSessionHasNoErrors();

        $this->assertTrue($this->storedAnswer($question)->is_correct);
    }

    public function test_une_case_en_trop_ou_en_moins_est_fausse(): void
    {
        $question = $this->openQuestion($this->multiple());
        $other = $this->quizTicket($this->tenant, $this->event, name: 'Autre Invite');
        $otherDevice = bin2hex(random_bytes(32));
        $this->tenant->asCurrent(fn () => QuizPlayer::factory()->forTicket($other)->create([
            'quiz_id' => $this->quiz->id,
            'device_token_hash' => QuizPlayer::hashToken($otherDevice),
        ]));

        $this->answer($question, $this->ids($question, ['B', 'C']))->assertSessionHasNoErrors();
        $this->answer($question, $this->ids($question, ['A', 'B', 'C', 'D']), $otherDevice)->assertSessionHasNoErrors();

        $this->tenant->asCurrent(fn () => $this->assertSame(0, QuizAnswer::where('is_correct', true)->count()));
    }

    public function test_une_option_d_une_autre_question_est_refusee(): void
    {
        $question = $this->openQuestion($this->single());
        $foreign = $this->multiple();
        $foreignOption = $this->tenant->asCurrent(fn () => $foreign->options()->value('id'));

        $this->answer($question, [$foreignOption])->assertSessionHasErrors('answer');
    }

    public function test_un_choix_unique_n_accepte_qu_une_option(): void
    {
        $question = $this->openQuestion($this->single());

        $this->answer($question, $this->ids($question, ['A', 'C']))->assertSessionHasErrors('answer');
    }

    public function test_un_second_envoi_ne_change_pas_la_reponse(): void
    {
        $question = $this->openQuestion($this->single());

        $this->answer($question, $this->ids($question, ['A']))->assertSessionHasNoErrors();
        $this->answer($question, $this->ids($question, ['C']))->assertSessionHasNoErrors();

        $this->tenant->asCurrent(function () use ($question) {
            $this->assertSame(1, QuizAnswer::where('quiz_question_id', $question->id)->count());
            $this->assertFalse(QuizAnswer::where('quiz_question_id', $question->id)->sole()->is_correct);
        });
    }

    public function test_sans_cookie_d_appareil_la_reponse_est_refusee(): void
    {
        $question = $this->openQuestion($this->single());

        $this->answer($question, $this->ids($question, ['C']), '')->assertSessionHasErrors('answer');
        $this->answer($question, $this->ids($question, ['C']), 'jeton-inconnu')->assertSessionHasErrors('answer');
    }

    public function test_un_joueur_dont_l_inscription_est_annulee_ne_repond_plus(): void
    {
        $question = $this->openQuestion($this->single());
        $this->tenant->asCurrent(fn () => Registration::findOrFail($this->ticket->registration_id)->update(['status' => RegistrationStatus::Cancelled]));

        $this->answer($question, $this->ids($question, ['C']))->assertSessionHasErrors('answer');
    }

    public function test_le_resultat_n_est_pas_lisible_avant_la_revelation(): void
    {
        $question = $this->openQuestion($this->single());
        $this->answer($question, $this->ids($question, ['C']));
        $page = $this->publicUrl($this->tenant, "e/{$this->event->public_token}/quiz");

        $this->withCookie(QuizDeviceCookie::Name, $this->device)->get($page)
            ->assertInertia(fn ($inertia) => $inertia->where('result', null)->where('state.correctOptionIds', null));

        $this->travel($question->duration_seconds + 3)->seconds();
        $this->tenant->asCurrent(fn () => app(HostQuiz::class)->reveal($this->quiz, $this->owner));

        $this->withCookie(QuizDeviceCookie::Name, $this->device)->get($page)
            ->assertInertia(fn ($inertia) => $inertia->where('result.correct', true)->where('result.won', false));

        $this->tenant->asCurrent(fn () => app(DrawQuizWinner::class)->handle($this->quiz, $this->owner));

        $this->withCookie(QuizDeviceCookie::Name, $this->device)->get($page)
            ->assertInertia(fn ($inertia) => $inertia->where('result.won', true)->where('state.winner.name', 'Kouame Aya'));
    }
}
