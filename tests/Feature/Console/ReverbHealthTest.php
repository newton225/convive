<?php

namespace Tests\Feature\Console;

use App\Support\Health\Checks\ReverbCheck;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Le controle du serveur temps reel du jeu de questions, sur l'ecran de sante technique.
 */
class ReverbHealthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.connections.reverb.options' => ['host' => 'reverb.test', 'port' => 8080, 'scheme' => 'http']]);
    }

    public function test_le_controle_passe_quand_le_serveur_repond(): void
    {
        Http::fake(['http://reverb.test:8080/up' => Http::response('', 200)]);

        $this->assertSame('ok', ReverbCheck::new()->run()->status->value);
    }

    public function test_le_controle_echoue_quand_le_serveur_ne_repond_pas(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->assertSame('failed', ReverbCheck::new()->run()->status->value);
    }

    public function test_le_controle_echoue_sur_une_reponse_en_erreur(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $this->assertSame('failed', ReverbCheck::new()->run()->status->value);
    }
}
