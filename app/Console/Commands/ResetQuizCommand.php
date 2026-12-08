<?php

namespace App\Console\Commands;

use App\Actions\Quiz\ResetQuiz;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Remet a zero le jeu de questions d'un evenement apres des essais (decision du proprietaire du projet,
 * 2026-12-08). Un jeu termine ne se relance pas depuis l'interface, pour que les gagnants annonces restent
 * vrais : c'est un geste de maintenance lance sur le serveur, pour une organisation et un evenement precis.
 *
 * Sans `--force`, la commande ne fait que montrer ce qu'elle effacerait.
 */
#[Signature('convive:quiz-reset {tenant : Adresse (slug) ou identifiant de l\'organisation} {event : Identifiant de l\'evenement} {--force : Remet reellement a zero, au lieu de lister}')]
#[Description('Remet a zero le jeu de questions d\'un evenement : reponses, tirages et joueurs effaces, questions gardees')]
class ResetQuizCommand extends Command
{
    public function handle(ResetQuiz $reset): int
    {
        $argument = (string) $this->argument('tenant');
        $tenant = Tenant::where('slug', $argument)->first()
            ?? (ctype_digit($argument) ? Tenant::find((int) $argument) : null);

        if ($tenant === null) {
            $this->components->error('Organisation introuvable.');

            return self::FAILURE;
        }

        return $tenant->run(function () use ($tenant, $reset) {
            $event = Event::find((int) $this->argument('event'));
            $quiz = $event === null ? null : Quiz::existingFor($event);

            if ($quiz === null) {
                $this->components->error('Aucun jeu pour cet evenement dans cette organisation.');

                return self::FAILURE;
            }

            $this->table(
                ['Organisation', 'Evenement', 'Etat', 'Questions gardees', 'Joueurs', 'Reponses', 'Tirages'],
                [[$tenant->name, $event->name, $quiz->phase->value, $quiz->questions()->count(), ...array_values($reset->counts($quiz))]],
            );

            if (! $this->option('force')) {
                $this->components->warn('Simulation : rien n\'a ete efface. Relancez avec --force pour remettre a zero.');

                return self::SUCCESS;
            }

            if ($this->input->isInteractive() && ! $this->components->confirm('Effacer definitivement les joueurs, les reponses et les gagnants de ce jeu ?')) {
                $this->components->warn('Abandon : rien n\'a ete efface.');

                return self::FAILURE;
            }

            $reset->handle($quiz);
            $this->components->info('Jeu remis a zero. Les telephones doivent le rejoindre de nouveau.');

            return self::SUCCESS;
        });
    }
}
