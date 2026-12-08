<?php

use App\Http\Controllers\Public\EventController as PublicEventController;
use App\Http\Controllers\Public\GuestClaimController as PublicGuestClaimController;
use App\Http\Controllers\Public\PaymentProofController as PublicPaymentProofController;
use App\Http\Controllers\Public\QuizController as PublicQuizController;
use App\Http\Controllers\Public\RegistrationController as PublicRegistrationController;
use App\Http\Controllers\Public\RegistrationDeletedController as PublicRegistrationDeletedController;
use App\Http\Controllers\Public\TicketController as PublicTicketController;
use App\Http\Controllers\Public\TicketPdfController;
use App\Http\Controllers\Public\WaitlistController as PublicWaitlistController;
use App\Http\Middleware\EndTenancy;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
 * Le parcours invite non authentifie. `InitializeTenancyBySubdomain` (stancl/tenancy) resout
 * le locataire par sous-domaine et initialise la tenancy avant que la route ne s'execute :
 * c'est le TenantFinder decrit dans CLAUDE.md pour ces liens. `PreventAccessFromCentralDomains`
 * ferme la route sur le domaine principal, ou aucun sous-domaine n'a de sens.
 *
 * Pas de liaison de route sur un identifiant : l'evenement est resolu par son jeton, a
 * l'interieur de la base du locataire deja active. Un jeton d'un autre locataire ne peut donc
 * pas etre trouve : c'est le cloisonnement lui-meme qui rend l'acces croise impossible, pas une
 * verification ajoutee dans le controleur.
 */
Route::middleware([
    PreventAccessFromCentralDomains::class,
    InitializeTenancyBySubdomain::class,
    EndTenancy::class,
    'throttle:public-link',
])->group(function () {
    Route::get('/e/{token}', [PublicEventController::class, 'show'])->name('public.events.show');

    // Le formulaire d'inscription (README ecran 4, etape 4) et sa reservation (ecran 5,
    // etape 5) : la seconde adressee par un jeton de reprise, jamais par l'identifiant de
    // l'inscription (CLAUDE.md, « Securite »).
    // « Inscription supprimee » (README ecran 11) : generique, voir le controleur.
    Route::get('/e/{token}/deleted', PublicRegistrationDeletedController::class)
        ->name('public.registrations.deleted');

    Route::get('/e/{token}/register', [PublicRegistrationController::class, 'create'])
        ->name('public.registrations.create');
    Route::post('/e/{token}/register', [PublicRegistrationController::class, 'store'])
        ->middleware('throttle:registration')
        ->name('public.registrations.store');
    // Placee avant `{resume}` : « recover » ne doit pas etre lu comme un jeton de reprise.
    Route::post('/e/{token}/register/recover', [PublicRegistrationController::class, 'recover'])
        ->middleware('throttle:resume-recovery')
        ->name('public.registrations.recover');
    Route::get('/e/{token}/register/{resume}', [PublicRegistrationController::class, 'show'])
        ->middleware('throttle:resume-view')
        ->name('public.registrations.show');
    Route::post('/e/{token}/register/{resume}/retry', [PublicRegistrationController::class, 'retry'])
        ->middleware('throttle:resume')
        ->name('public.registrations.retry');

    // Verification du telephone par code avant la reservation (SECURITY.md C3), quand
    // l'evenement l'exige. Renvoi du code limite a part : chaque envoi coute un message.
    Route::get('/e/{token}/register/{resume}/verify', [PublicRegistrationController::class, 'showVerification'])
        // L'attente du message interroge cette page toutes les trois secondes, soit vingt requetes
        // par minute : tout le plafond de `public-link` (20 par minute et par adresse). Elle a son
        // propre limiteur, et ne doit pas consommer celui des autres pages de la meme adresse.
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:verification-poll')
        ->name('public.registrations.verify.show');
    Route::post('/e/{token}/register/{resume}/verify', [PublicRegistrationController::class, 'verify'])
        ->middleware('throttle:resume')
        ->name('public.registrations.verify');
    // Verification par un message WhatsApp de l'invite : continuer une fois le message recu.
    Route::post('/e/{token}/register/{resume}/verify/whatsapp', [PublicRegistrationController::class, 'completeWhatsApp'])
        ->middleware('throttle:resume')
        ->name('public.registrations.verify.whatsapp');
    Route::post('/e/{token}/register/{resume}/verify/resend', [PublicRegistrationController::class, 'resendCode'])
        ->middleware('throttle:phone-code')
        ->name('public.registrations.verify.resend');

    // Le lien signe des envois programmes et rappels (README 2.7, etape 8) : une tache planifiee
    // ne connait plus le jeton de reprise en clair, seule son empreinte est stockee. La signature
    // se verifie dans le controleur (`Registration::notificationToken()`), pas de middleware
    // `signed` de Laravel : la construction de l'URL contourne deliberement `route()`/`url()`,
    // qui deriveraient l'hote de la requete HTTP courante plutot que du sous-domaine du
    // locataire (meme raison que `Event::publicUrl()`).
    Route::get('/e/{token}/register/{registration}/link', [PublicRegistrationController::class, 'link'])
        ->name('public.registrations.link');

    // Le lien individuel d'un billet (README 2.8, un billet par personne), transmis par l'invite
    // a un accompagnateur. Signature HMAC verifiee dans le controleur, pour la meme raison que le
    // lien signe ci-dessus.
    Route::get('/e/{token}/ticket/{ticket}', [PublicTicketController::class, 'show'])
        ->name('public.tickets.show');

    // La reclamation d'un invite (decision du 2026-10-09) : le dossier se prouve par la signature
    // du lien de retour, jamais par un identifiant seul.
    Route::post('/e/{token}/register/{registration}/claim', [PublicGuestClaimController::class, 'store'])
        ->middleware('throttle:guest-claim')
        ->name('public.registrations.claim.store');

    // Les billets en PDF (README 2.8), a garder hors ligne pour l'entree : un billet seul, par
    // son lien individuel, ou tout le groupe, par le lien signe de la carte. Memes signatures.
    Route::get('/e/{token}/ticket/{ticket}/pdf', [TicketPdfController::class, 'single'])
        ->name('public.tickets.pdf');
    Route::get('/e/{token}/register/{registration}/tickets.pdf', [TicketPdfController::class, 'group'])
        ->name('public.registrations.tickets-pdf');

    // Le depot de la preuve (README ecran 5 etape 2 et 3, ecran 6), etape 6. Cle de debit
    // propre a cette route (CLAUDE.md, table des limiteurs) : 5 par heure, plus stricte que le
    // `public-link` du groupe, deja applique par ailleurs.
    Route::post('/e/{token}/register/{resume}/proof', [PublicPaymentProofController::class, 'store'])
        ->middleware('throttle:proof-submission')
        ->name('public.registrations.proof.store');

    // La liste d'attente (README ecran 10, 2.3) : dernier morceau de l'etape 5. Meme regle de
    // jeton de reprise que la reservation, jamais l'identifiant de l'entree.
    Route::get('/e/{token}/waitlist', [PublicWaitlistController::class, 'create'])
        ->name('public.waitlist.create');
    Route::post('/e/{token}/waitlist', [PublicWaitlistController::class, 'store'])
        ->name('public.waitlist.store');
    Route::get('/e/{token}/waitlist/{resume}', [PublicWaitlistController::class, 'show'])
        ->middleware('throttle:resume-view')
        ->name('public.waitlist.show');
    Route::post('/e/{token}/waitlist/{resume}/finalize', [PublicWaitlistController::class, 'finalize'])
        ->middleware('throttle:resume')
        ->name('public.waitlist.finalize');

    // Le jeu de questions sur le telephone de l'invite (decision du 2026-12-06). Hors de
    // `public-link` : toute une salle sur le wifi de la salle partage une ou deux adresses, et la
    // page se relit a chaque question. Chaque route a son limiteur, cle sur le telephone ou le billet.
    Route::get('/e/{token}/quiz', [PublicQuizController::class, 'show'])
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-state')
        ->name('public.quiz.show');
    Route::post('/e/{token}/quiz/join', [PublicQuizController::class, 'join'])
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-join')
        ->name('public.quiz.join');
    Route::post('/e/{token}/quiz/answers', [PublicQuizController::class, 'answer'])
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-answer')
        ->name('public.quiz.answer');

    // La partie d'essai (decision du 2026-12-07) : memes pages, le code de l'essai a la place du billet.
    Route::get('/e/{token}/quiz/trial/{code}', [PublicQuizController::class, 'show'])
        ->where('code', '[0-9a-f]{64}')
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-state')
        ->name('public.quiz.trial.show');
    // Le billet fictif d'une carte d'essai, envoye par WhatsApp depuis la page des cartes.
    Route::get('/e/{token}/quiz/trial/{code}/ticket/{card}', [PublicQuizController::class, 'trialTicket'])
        ->where(['code' => '[0-9a-f]{64}', 'card' => '[0-9a-f]{64}'])
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-state')
        ->name('public.quiz.trial.ticket');
    Route::post('/e/{token}/quiz/trial/{code}/join', [PublicQuizController::class, 'joinTrial'])
        ->where('code', '[0-9a-f]{64}')
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-trial-join')
        ->name('public.quiz.trial.join');
    Route::post('/e/{token}/quiz/trial/{code}/answers', [PublicQuizController::class, 'answer'])
        ->where('code', '[0-9a-f]{64}')
        ->withoutMiddleware('throttle:public-link')
        ->middleware('throttle:quiz-answer')
        ->name('public.quiz.trial.answer');
});
