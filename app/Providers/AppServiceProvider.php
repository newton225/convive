<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Contracts\SubscriptionBillingGateway;
use App\Contracts\WhatsAppSender;
use App\Enums\ConsoleArea;
use App\Http\Middleware\EnforceAbsoluteSessionLifetime;
use App\Models\AuditEntry;
use App\Models\ScanEvent;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Policies\AuditPolicy;
use App\Policies\ReportPolicy;
use App\Policies\ScanPolicy;
use App\Settings\ProtectionSettings;
use App\Support\AuditChain;
use App\Support\AuditTrail;
use App\Support\Console\ConsoleAccess;
use App\Support\EventReport;
use App\Support\LogWhatsAppSender;
use App\Support\PasswordPolicy;
use App\Support\PhoneNumber;
use App\Support\Quiz\QuizDeviceCookie;
use App\Support\Search\UnaccentedSearch;
use App\Support\Sms\LogSmsSender;
use App\Support\Sms\OrangeSmsSender;
use App\Support\Stripe\StripeApi;
use App\Support\Stripe\StripeSubscriptionBillingGateway;
use App\Support\UnconfiguredBillingGateway;
use App\Support\WhatsApp\MetaWhatsAppSender;
use App\Support\WhatsApp\TwilioWhatsAppSender;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Exports et imports de releve permis par heure et par utilisateur. SECURITY.md M3 en demande
     * 5 : compromis accepte par le proprietaire du projet (2026-10-01), la limite basse bloquait
     * l'impression des listes de controle de plusieurs evenements le meme jour. La fuite par
     * export reste couverte par la journalisation, l'alerte au Proprietaire et le filigrane.
     */
    public const ExportsPerHour = 30;

    /**
     * Register any application services.
     *
     * `WhatsAppSender` derriere une interface dediee (CLAUDE.md, « Pile imposee ») : seul cet
     * appel change le jour ou un vrai client WhatsApp Business API remplace le palliatif qui
     * ecrit dans le journal.
     */
    public function register(): void
    {
        // Le service choisi par `WHATSAPP_DRIVER` (decision du proprietaire du projet, 2026-10-03) :
        // Twilio pour commencer, Meta en direct ensuite, sans toucher au code. Sans service, ou sans
        // ses identifiants, le journal : rien ne part, et la console le dit.
        $this->app->bind(WhatsAppSender::class, function () {
            $twilio = (array) config('services.whatsapp.twilio');
            $meta = (array) config('services.whatsapp.meta');

            return match (config('services.whatsapp.driver')) {
                'twilio' => filled($twilio['account_sid'] ?? null) && filled($twilio['auth_token'] ?? null) && filled($twilio['from'] ?? null)
                    ? new TwilioWhatsAppSender((string) $twilio['account_sid'], (string) $twilio['auth_token'], (string) $twilio['from'])
                    : new LogWhatsAppSender,
                'meta' => filled($meta['access_token'] ?? null) && filled($meta['phone_number_id'] ?? null)
                    ? new MetaWhatsAppSender(
                        (string) $meta['access_token'],
                        (string) $meta['phone_number_id'],
                        (string) ($meta['api_version'] ?? 'v23.0'),
                        (string) ($meta['template_language'] ?? 'fr'),
                    )
                    : new LogWhatsAppSender,
                default => new LogWhatsAppSender,
            };
        });

        // Le service SMS choisi par `SMS_DRIVER` (code de verification du telephone) ; sans service,
        // ou sans ses identifiants, le journal.
        $this->app->bind(SmsSender::class, function () {
            $orange = (array) config('services.sms.orange');

            return config('services.sms.driver') === 'orange' && filled($orange['client_id'] ?? null) && filled($orange['client_secret'] ?? null)
                ? new OrangeSmsSender((string) $orange['client_id'], (string) $orange['client_secret'], filled($orange['sender_name'] ?? null) ? (string) $orange['sender_name'] : null)
                : new LogSmsSender;
        });

        // Le fournisseur de paiement de l'abonnement : Stripe des que `STRIPE_SECRET` est renseigne,
        // sinon chaque operation refuse explicitement (l'ecran d'abonnement affiche un message clair).
        $this->app->bind(StripeApi::class, fn () => new StripeApi(new StripeClient((string) config('services.stripe.secret'))));
        $this->app->bind(SubscriptionBillingGateway::class, fn ($app) => filled(config('services.stripe.secret'))
            ? $app->make(StripeSubscriptionBillingGateway::class)
            : $app->make(UnconfiguredBillingGateway::class));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureActivityLog();
        self::configurePaymentProofDisk();
        self::configureEventVideoDisk();
        $this->configureSessionsAndProxies();

        Notification::extend('whatsapp', fn ($app) => $app->make(WhatsAppChannel::class));
        Notification::extend('sms', fn ($app) => $app->make(SmsChannel::class));

        // Recherche sans accents : la base centrale et celle de chaque organisation la recoivent a
        // leur ouverture (`UnaccentedSearch`).
        Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => UnaccentedSearch::prepare($event->connection));

        foreach (DB::getConnections() as $connection) {
            UnaccentedSearch::prepare($connection);
        }
    }

    /**
     * Force le disque des preuves de paiement a se servir en piece jointe (SECURITY.md H1) :
     * `Illuminate\Filesystem\ServeFile` sert un disque local en affichage direct par defaut, ce
     * qui convient a un logo de marque mais jamais a une capture d'ecran deposee par un invite
     * inconnu. Point d'extension officiel (`serveUsing()`), pas une reecriture de la route de
     * service generee par `serve => true`.
     *
     * Statique et publique, pas `protected` comme les autres `configure*()` d'ici : instancier
     * ce provider via le conteneur pour rappeler la methode (`app(AppServiceProvider::class)`)
     * echoue, son constructeur attend l'instance `Application` que Laravel lui passe a l'amorcage,
     * pas une resolue a la volee. Les tests qui isolent ce disque sur une racine temporaire
     * doivent pouvoir reposer ce comportement une fois le disque oublie
     * (`Storage::forgetDisk()`), voir `Tests\Feature\Public\PaymentProofTest`.
     */
    public static function configurePaymentProofDisk(): void
    {
        Storage::disk('payment_proofs')->serveUsing(
            fn (Request $request, string $path, array $headers) => Storage::disk('payment_proofs')
                // `no-referrer` (SECURITY.md H2) : l'URL signee d'un recu ne doit jamais partir
                // dans l'en-tete `Referer` d'une page tierce. La route de service generee par
                // `serve => true` ne passe pas par `SetSecurityHeaders` (groupe `web`).
                ->download($path, headers: [
                    'X-Content-Type-Options' => 'nosniff',
                    'Referrer-Policy' => 'no-referrer',
                    ...$headers,
                ]),
        );
    }

    /**
     * Sert les videos de presentation par morceaux (requetes `Range`) quand elles sont sur le disque du
     * serveur (decision du 2026-10-31). La route de service de Laravel envoie le fichier d'un bloc, sans
     * `Accept-Ranges` : un navigateur ne peut alors pas lire un mp4 dont l'index est en fin de fichier avant de
     * l'avoir telecharge en entier (le quart de cercle qui tourne), et Safari refuse de le lire. Point d'extension
     * officiel (`serveUsing()`) ; `BinaryFileResponse` traite `Range`, `If-Modified-Since` et les en-tetes de
     * taille. Chez un stockage S3 (R2), ce sont ses propres URL signees qui s'en chargent.
     *
     * Statique et publique, pour la meme raison que `configurePaymentProofDisk()`.
     */
    public static function configureEventVideoDisk(): void
    {
        if (config('filesystems.disks.event_videos.driver') !== 'local') {
            return;
        }

        Storage::disk('event_videos')->serveUsing(function (Request $request, string $path, array $headers) {
            // Le chemin est signe par la route, mais un fichier sorti du dossier des videos ne se sert jamais.
            abort_if(str_contains($path, '..'), 404);

            return response()->file(Storage::disk('event_videos')->path($path), [
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
                ...$headers,
            ]);
        });
    }

    /**
     * Proxys de confiance et depart de la session (SECURITY.md C3 et « Deconnexion et sessions »).
     *
     * `TrustProxies::at()` ici plutot que `trustProxies()` dans `bootstrap/app.php` : la liste
     * vient de la configuration, qui n'est pas encore chargee quand ce fichier s'execute.
     */
    protected function configureSessionsAndProxies(): void
    {
        $proxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('convive.security.trusted_proxies')),
        )));

        // `*` n'est jamais applique, meme demande : `convive:production-check` le signale.
        if ($proxies !== [] && ! in_array('*', $proxies, true)) {
            TrustProxies::at($proxies);
        }

        Event::listen(Login::class, fn () => session()->put(
            EnforceAbsoluteSessionLifetime::SessionKey,
            now()->getTimestamp(),
        ));
    }

    /**
     * Attache l'adresse IP et l'agent utilisateur a chaque entree du journal d'audit
     * (CLAUDE.md, « Securite » : « acteur, action, ressource, adresse IP et agent utilisateur »).
     *
     * Point d'extension du modele plutot qu'un ajout a chacun des appels `activity()->...->log()`
     * repartis dans l'application : un seul endroit, aucun oubli possible sur un futur appel.
     * Hors contexte HTTP (console, tache planifiee), `request()->ip()` et `->userAgent()` valent
     * simplement `null` : rien a deviner, rien a falsifier.
     */
    protected function configureActivityLog(): void
    {
        // `AuditEntry`, pas `Activity` : les evenements de modele sont propres a chaque classe, et
        // c'est `AuditEntry` que le paquet instancie (`activitylog.activity_model`).
        AuditEntry::creating(function (AuditEntry $activity): void {
            $activity->properties = collect($activity->properties)->merge([
                'ip' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            // En dernier : l'empreinte couvre l'adresse IP et l'agent utilisateur (SECURITY.md M6).
            AuditChain::link($activity);
        });

        AuditEntry::created(fn () => AuditChain::release());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        $this->configureRateLimiters();
        $this->configurePolicies();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Les memes regles partout, developpement compris (decision du 2026-10-04) : voir
        // `PasswordPolicy`, que l'indicateur de l'ecran lit aussi.
        Password::defaults(fn (): Password => PasswordPolicy::rule());
    }

    /**
     * Register the named rate limiters listed in CLAUDE.md.
     *
     * Deux sont definis pour l'instant : le lien public d'inscription, et la soumission de
     * preuve, les deux surfaces non authentifiees construites jusqu'ici. Les autres (2FA hors
     * Fortify, reprise, scan, exports) arrivent avec les etapes qui les introduisent.
     */
    protected function configureRateLimiters(): void
    {
        // Cent vingt par minute et par adresse (decision du 2026-10-13, la table de CLAUDE.md n'est
        // qu'indicative) : les operateurs mobiles partagent peu d'adresses entre beaucoup d'abonnes,
        // et un lien distribue sur un groupe WhatsApp amene des dizaines d'invites de la meme adresse
        // en quelques secondes. Cela arrete toujours un aspirateur de site.
        RateLimiter::for('public-link', fn ($request) => Limit::perMinute(120)->by($request->ip()));

        // Un refus (validation, numero deja pris) n'est pas une reservation creee : seuls les envois
        // acceptes comptent dans les plafonds de creation, sans quoi une faute de saisie use le
        // quota d'une famille derriere la meme adresse. Un plafond plus large compte tout, pour
        // borner quand meme qui martelle le formulaire.
        $accepted = fn ($response) => $response->isRedirection() && ! session()->has('errors');

        // Cle inscription plus adresse IP (table de CLAUDE.md) : le jeton de reprise identifie
        // l'inscription sans exposer son identifiant sequentiel dans la cle du limiteur.
        // Cinq depots acceptes par heure ; une capture refusee (format, poids) ne compte pas, sinon
        // cinq essais rates bloqueraient l'invite une heure alors que son decompte dure dix minutes.
        RateLimiter::for('proof-submission', fn ($request) => [
            Limit::perHour(5)->by($request->route('resume').'|'.$request->ip())->after($accepted),
            Limit::perHour(30)->by('attempts|'.$request->route('resume').'|'.$request->ip()),
        ]);

        // Par utilisateur : un agent d'accueil authentifie, jamais par IP (plusieurs postes
        // d'un meme poste de controle peuvent partager une adresse).
        RateLimiter::for('scan', fn ($request) => Limit::perMinute(60)->by($request->user()?->id));

        // Demande d'aide au support : chaque demande ecrit a toute l'equipe Convive.
        RateLimiter::for('support-request', fn ($request) => Limit::perHour(5)->by($request->user()?->id));

        // Exports (Excel/CSV/PDF/listes de controle) et import de releve (table de CLAUDE.md).
        // 30 par heure au depart : un organisateur qui imprime les listes de controle de plusieurs
        // evenements le meme jour atteignait l'ancienne limite de 5 sans rien faire d'anormal. La
        // valeur en vigueur se regle depuis la console (`ProtectionSettings`), lue a chaque requete.
        RateLimiter::for('exports', fn ($request) => Limit::perHour(app(ProtectionSettings::class)->exports_per_hour)
            ->by($request->user()?->id));

        // Renvoi du code de verification du telephone (SECURITY.md C3) : chaque envoi coute un
        // message, 3 par tranche de 10 minutes et par inscription plus IP.
        RateLimiter::for('phone-code', fn ($request) => Limit::perMinutes(10, 3)
            ->by((string) $request->route('resume').'|'.$request->ip()));

        // Reclamation d'un invite : trois par heure et par dossier plus adresse IP, un message lu par
        // une personne de l'organisation ne se genere pas en boucle.
        RateLimiter::for('guest-claim', function ($request) {
            $registration = $request->route('registration');

            return Limit::perHour(3)->by(
                (string) ($registration instanceof Model ? $registration->getKey() : $registration).'|'.$request->ip(),
            );
        });

        // Lien de reprise (table de CLAUDE.md, SECURITY.md H3) : 10 par heure, jeton plus IP.
        RateLimiter::for('resume', fn ($request) => Limit::perHour(10)
            ->by((string) $request->route('resume').'|'.$request->ip()));

        // La page de reservation, en lecture seule : l'invite y revient pour copier un numero de
        // versement ou voir le decompte, chaque ouverture ne doit pas user les dix gestes par heure de
        // `resume`. Le plafond par adresse, tous jetons confondus, borne qui essaierait des jetons.
        RateLimiter::for('resume-view', fn ($request) => [
            Limit::perHour(60)->by((string) $request->route('resume').'|'.$request->ip()),
            Limit::perHour(600)->by('ip|'.$request->ip()),
        ]);

        // L'attente du message WhatsApp de l'invite (page de verification) : la page interroge le
        // serveur toutes les trois secondes, soit vingt fois par minute. Le limiteur `resume`, a dix
        // par heure, la bloquait au bout d'une demi-minute. Cette route ne fait que lire un etat
        // (message recu ou non) : une marge au-dessus du rythme normal suffit.
        // Le jeu de questions (decision du 2026-12-06) : toute une salle derriere le meme wifi, donc
        // jamais une cle sur l'adresse seule. Le telephone se reconnait a son cookie d'appareil, le
        // billet a son identifiant ; un visiteur sans l'un ni l'autre a la limite du lien public.
        RateLimiter::for('quiz-join', fn ($request) => Limit::perMinute(10)
            ->by('quiz-join|'.(string) ($request->input('ticket') ?? hash('sha256', (string) $request->input('qr'))).'|'.$request->ip()));
        // Partie d'essai : un prenom, ni billet ni QR. Toute l'equipe peut la rejoindre derriere le meme wifi.
        RateLimiter::for('quiz-trial-join', fn ($request) => Limit::perMinute(30)
            ->by('quiz-trial-join|'.(string) $request->route('code').'|'.$request->ip()));
        RateLimiter::for('quiz-state', fn ($request) => self::quizDeviceLimit($request, 60, 'quiz-state'));
        RateLimiter::for('quiz-answer', fn ($request) => self::quizDeviceLimit($request, 30, 'quiz-answer'));

        RateLimiter::for('verification-poll', fn ($request) => Limit::perMinute(30)
            ->by((string) $request->route('resume').'|'.$request->ip()));

        // « Retrouver ma reservation » : chaque envoi coute un message WhatsApp a l'organisation.
        // Trois par heure et par numero (on ne harcele pas un telephone), dix par adresse IP.
        RateLimiter::for('resume-recovery', function ($request) {
            $phone = (string) $request->input('phone');

            return [
                Limit::perHour(3)->by('phone|'.(PhoneNumber::normalize($phone) ?? preg_replace('/\D+/', '', $phone))),
                Limit::perHour(10)->by('ip|'.$request->ip()),
            ];
        });

        // Creation de reservation par le lien public (SECURITY.md C3) : une reservation bloque des
        // places pendant sa duree, un script qui en cree en boucle epuise l'evenement. Plafond
        // par adresse IP, et plus large par sous-reseau /24 (IPv4) pour les rotations d'adresse
        // voisines. Fenetre de dix minutes, la duree d'une reservation par defaut.
        RateLimiter::for('registration', function ($request) use ($accepted) {
            $ip = (string) $request->ip();
            $subnet = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                ? implode('.', array_slice(explode('.', $ip), 0, 3)).'.0/24'
                : $ip;

            return [
                Limit::perMinutes(10, 10)->by('registration:ip:'.$ip)->after($accepted),
                Limit::perMinutes(10, 100)->by('registration:subnet:'.$subnet)->after($accepted),
                Limit::perMinutes(10, 60)->by('registration:attempts:'.$ip),
            ];
        });

        // Rejeu du second facteur avant une action sensible (comptes de versement,
        // SECURITY.md C1). Cle session utilisateur (table de CLAUDE.md), pas `login.id` :
        // contrairement au limiteur `two-factor` de Fortify, l'utilisateur est deja authentifie.
        RateLimiter::for('two-factor-reconfirm', fn ($request) => Limit::perMinute(5)
            ->by($request->user()?->id ?: $request->session()->getId()));
    }

    /**
     * Register the policies that are not resolved by Laravel's model naming convention
     * (`App\Policies\ScanPolicy` covers an action, not a single Eloquent model).
     */
    protected function configurePolicies(): void
    {
        Gate::policy(ScanEvent::class, ScanPolicy::class);
        Gate::policy(EventReport::class, ReportPolicy::class);
        Gate::policy(AuditTrail::class, AuditPolicy::class);

        // La console d'exploitation (README section 3) : ouverte a l'equipe editeur, chaque profil
        // n'y ouvrant que ses ecrans. `ConsoleAccess` en est la seule source de verite.
        Gate::define('console.access', fn (User $user) => ConsoleAccess::profileOf($user) !== null);
        Gate::define('console.area', fn (User $user, string $area) => ($zone = ConsoleArea::tryFrom($area)) !== null
            && ConsoleAccess::allows($user, $zone));
    }

    /**
     * Limit a game request by the phone's device cookie, or by the address with the public link's
     * allowance when the phone does not play yet.
     */
    private static function quizDeviceLimit(Request $request, int $perMinute, string $name): Limit
    {
        // Sur l'adresse de la partie d'essai, le telephone porte le cookie de l'essai.
        $device = $request->cookie($request->route('code') === null ? QuizDeviceCookie::Name : QuizDeviceCookie::RehearsalName);

        return is_string($device) && $device !== ''
            ? Limit::perMinute($perMinute)->by("{$name}|device|".hash('sha256', $device))
            : Limit::perMinute(120)->by("{$name}|ip|".$request->ip());
    }
}
