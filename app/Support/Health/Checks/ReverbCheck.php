<?php

namespace App\Support\Health\Checks;

use Illuminate\Support\Facades\Http;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Throwable;

/**
 * Le serveur temps reel du jeu de questions (Laravel Reverb) : s'il ne repond pas, l'ecran projete
 * et les telephones ne suivent plus la partie. Lit la route `/up` du serveur, a l'adresse ou
 * l'application lui publie ses evenements.
 */
class ReverbCheck extends Check
{
    public function run(): Result
    {
        $options = (array) config('broadcasting.connections.reverb.options');
        $url = sprintf('%s://%s:%s/up', $options['scheme'] ?? 'https', $options['host'] ?? 'localhost', $options['port'] ?? 443);
        $result = Result::make()->meta(['url' => $url]);

        try {
            $response = Http::timeout(3)->get($url);
        } catch (Throwable $exception) {
            return $result->failed('Reverb unreachable: '.$exception->getMessage());
        }

        return $response->successful()
            ? $result->ok()
            : $result->failed('Reverb answered '.$response->status().'.');
    }
}
