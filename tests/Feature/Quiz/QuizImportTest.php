<?php

namespace Tests\Feature\Quiz;

use App\Enums\TenantPermission;
use App\Models\QuizQuestion;
use App\Models\QuizRound;
use App\Models\User;
use App\Settings\ProtectionSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Support\SessionKey;
use Tests\TestCase;

/**
 * Importer des questions avec un apercu (spec, « Importation ») : l'apercu n'enregistre rien,
 * l'import ajoute sans ecraser, et un lot avec une erreur n'ajoute rien.
 */
class QuizImportTest extends TestCase
{
    use QuizScenario;
    use RefreshDatabase;

    private function series(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/quiz/series.txt'));
    }

    /**
     * Les quatre series sans l'etoile en trop de la troisieme serie (question 6, proposition D).
     */
    private function cleanSeries(): string
    {
        return str_replace('Dieu a donné* l', 'Dieu a donné l', $this->series());
    }

    public function test_l_apercu_n_enregistre_rien(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.preview', [$tenant, $event]), ['text' => $this->series()])
            ->assertSessionHasNoErrors();

        $rows = session(SessionKey::FLASH_DATA)['quizImportPreview'];
        $this->assertCount(40, $rows);
        $this->assertSame(['quiz.import.errors.star_inside'], $rows[25]['errors']);

        $tenant->asCurrent(fn () => $this->assertSame(0, QuizQuestion::count()));
    }

    public function test_la_confirmation_ajoute_les_quarante_questions(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.confirm', [$tenant, $event]), ['text' => $this->cleanSeries()])
            ->assertSessionHasNoErrors();

        $tenant->asCurrent(function () {
            $this->assertSame(4, QuizRound::count());
            $this->assertSame(40, QuizQuestion::count());
            $this->assertSame([1, 2, 3, 4], QuizRound::orderBy('position')->pluck('position')->map(fn ($p) => (int) $p)->all());
        });
    }

    public function test_un_second_import_ajoute_sans_ecraser(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $url = route('tenants.events.quiz.import.confirm', [$tenant, $event]);

        $this->actingAs($owner)->post($url, ['text' => $this->cleanSeries()])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($url, ['text' => "Bonus\n1. Question bonus ?\nVrai*\nFaux\n"])->assertSessionHasNoErrors();

        $tenant->asCurrent(function () {
            $this->assertSame(41, QuizQuestion::count());
            $this->assertSame(5, QuizRound::count());
        });
    }

    public function test_reimporter_une_serie_signale_chaque_question_deja_dans_le_jeu(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.confirm', [$tenant, $event]), ['text' => $this->cleanSeries()])
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.preview', [$tenant, $event]), ['text' => $this->cleanSeries()])
            ->assertSessionHasNoErrors();
        $rows = session(SessionKey::FLASH_DATA)['quizImportPreview'];
        $this->assertSame(['quiz.import.errors.duplicate'], $rows[0]['errors']);
        $this->assertCount(40, array_filter($rows, fn (array $row) => in_array('quiz.import.errors.duplicate', $row['errors'], true)));

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.confirm', [$tenant, $event]), ['text' => $this->cleanSeries()])
            ->assertSessionHasErrors('import');
        $tenant->asCurrent(fn () => $this->assertSame(40, QuizQuestion::count()));
    }

    public function test_une_question_repetee_dans_le_meme_collage_est_signalee(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $text = "Bonus\n1. Moise a-t-il traverse la mer Rouge ?\nVrai*\nFaux\n\n2. Moïse a t il traversé la mer rouge?\nVrai*\nFaux\n";

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.preview', [$tenant, $event]), ['text' => $text])
            ->assertSessionHasNoErrors();
        $rows = session(SessionKey::FLASH_DATA)['quizImportPreview'];

        $this->assertSame([], $rows[0]['errors']);
        $this->assertSame(['quiz.import.errors.duplicate'], $rows[1]['errors']);
    }

    public function test_un_lot_avec_une_erreur_n_ajoute_rien(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->post(route('tenants.events.quiz.import.confirm', [$tenant, $event]), ['text' => $this->series()])
            ->assertSessionHasErrors('import');

        $tenant->asCurrent(fn () => $this->assertSame(0, QuizQuestion::count()));
    }

    public function test_seuls_les_fichiers_excel_et_csv_sont_acceptes(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $url = route('tenants.events.quiz.import.preview', [$tenant, $event]);
        $csv = "Manche;Question;Type;A;B;C;D;Bonnes reponses;Duree (s)\nCulture;Capitale ?;choix unique;Abidjan;Yamoussoukro;;;B;\n";

        $this->actingAs($owner)
            ->post($url, ['file' => UploadedFile::fake()->createWithContent('questions.csv', $csv)])
            ->assertSessionHasNoErrors();
        $this->assertCount(1, session(SessionKey::FLASH_DATA)['quizImportPreview']);

        $this->actingAs($owner)
            ->post($url, ['file' => UploadedFile::fake()->create('questions.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $this->actingAs($owner)
            ->post($url, ['file' => UploadedFile::fake()->createWithContent('questions.txt', $csv)])
            ->assertSessionHasErrors('file');
    }

    public function test_le_modele_se_telecharge(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        $this->actingAs($owner)
            ->get(route('tenants.events.quiz.import.template', [$tenant, $event]))
            ->assertOk()
            ->assertDownload('modele-questions.xlsx');
    }

    public function test_l_import_est_reserve_a_qui_prepare_le_jeu(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);
        $host = $this->quizMember($tenant, [TenantPermission::EventsView, TenantPermission::QuizHost]);
        $stranger = User::factory()->withTwoFactor()->create();
        $url = route('tenants.events.quiz.import.confirm', [$tenant, $event]);

        $this->actingAs($host)->post($url, ['text' => $this->cleanSeries()])->assertForbidden();
        $this->actingAs($stranger)->post($url, ['text' => $this->cleanSeries()])->assertNotFound();
    }

    public function test_l_import_compte_dans_la_limite_des_exports(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $tenant = $this->quizTenant($owner);
        $event = $this->quizEvent($tenant);

        app(ProtectionSettings::class)->fill(['exports_per_hour' => 2])->save();
        $url = route('tenants.events.quiz.import.preview', [$tenant, $event]);

        $this->actingAs($owner)->post($url, ['text' => $this->series()])->assertRedirect();
        $this->actingAs($owner)->post($url, ['text' => $this->series()])->assertRedirect();
        $this->actingAs($owner)->post($url, ['text' => $this->series()])->assertTooManyRequests();
    }
}
