<?php

use App\Enums\TreasuryTable;
use App\Http\Controllers\Events\EntryControlController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Events\EventSettingsController;
use App\Http\Controllers\Events\EventTicketTemplateController;
use App\Http\Controllers\Events\GuestClaimController;
use App\Http\Controllers\Events\PaymentProofController;
use App\Http\Controllers\Events\QuizController;
use App\Http\Controllers\Events\QuizHostController;
use App\Http\Controllers\Events\QuizImportController;
use App\Http\Controllers\Events\QuizModeController;
use App\Http\Controllers\Events\QuizQuestionController;
use App\Http\Controllers\Events\QuizRehearsalController;
use App\Http\Controllers\Events\QuizRoundController;
use App\Http\Controllers\Events\QuizWinnerController;
use App\Http\Controllers\Events\ReconciliationController;
use App\Http\Controllers\Events\RegistrationCardController;
use App\Http\Controllers\Events\RegistrationController;
use App\Http\Controllers\Events\RegistrationHistoryController;
use App\Http\Controllers\Events\RegistrationResumeLinkController;
use App\Http\Controllers\Events\ReportController;
use App\Http\Controllers\Events\ScanController;
use App\Http\Controllers\Events\SeatingController;
use App\Http\Controllers\Events\TreasuryController;
use App\Http\Middleware\EnsureTenantIsNotSuspended;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\EnsureTwoFactorForProfile;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
 * Le back-office des evenements. Il vit sous le prefixe du locataire, et non sous `settings` :
 * un evenement est le produit, pas un reglage.
 *
 * `{event}` se resout directement (`Event::find()`) : la base active au moment de la liaison
 * est deja celle du locataire (EnsureTenantMembership, priorise avant SubstituteBindings), un
 * evenement d'une autre organisation n'existe simplement pas sur cette connexion. Pas de
 * `scopeBindings()` ici : elle forcerait Laravel a resoudre `{event}` via une relation
 * `Tenant::events()`, qui n'existe plus (l'evenement vit dans une autre base physique, voir
 * CLAUDE.md, « Multi-locataire »). `scopeBindings()` reste utile pour `{member}` et
 * `{invitation}` sur d'autres groupes de routes, resolus via les relations centrales de `Tenant`.
 */
Route::prefix('{tenant}')
    ->middleware(['auth', 'verified', EnsureTenantMembership::class, EnsureTwoFactorForProfile::class, EnsureTenantIsNotSuspended::class])
    ->group(function () {
        Route::get('events', [EventController::class, 'index'])->name('tenants.events.index');
        Route::get('events/new', [EventController::class, 'create'])->name('tenants.events.create');
        Route::post('events', [EventController::class, 'store'])->middleware('precognitive')->name('tenants.events.store');
        Route::get('events/{event}', [EventController::class, 'edit'])->name('tenants.events.edit');
        Route::patch('events/{event}', [EventController::class, 'update'])->middleware('precognitive')->name('tenants.events.update');
        Route::post('events/{event}/publish', [EventController::class, 'publish'])->name('tenants.events.publish');
        Route::post('events/{event}/close', [EventController::class, 'close'])->name('tenants.events.close');

        // Vitrine du site produit (CLAUDE.md, « Annonce sur le site produit »), opt-in, distinct
        // de la publication.
        Route::post('events/{event}/announce', [EventController::class, 'announce'])->name('tenants.events.announce');
        Route::delete('events/{event}/announce', [EventController::class, 'withdrawAnnouncement'])->name('tenants.events.announce.withdraw');
        Route::post('events/{event}/duplicate', [EventController::class, 'duplicate'])->name('tenants.events.duplicate');
        Route::delete('events/{event}', [EventController::class, 'destroy'])->name('tenants.events.destroy');

        // Le visuel de l'evenement (README ecran 13), distinct des fichiers de marque de
        // l'organisation.
        Route::post('events/{event}/visual', [EventController::class, 'storeVisual'])->name('tenants.events.visual.store');
        Route::delete('events/{event}/visual', [EventController::class, 'destroyVisual'])->name('tenants.events.visual.destroy');

        // La video courte de presentation de l'evenement (decision du 2026-10-31).
        Route::post('events/{event}/video', [EventController::class, 'storeVideo'])->name('tenants.events.video.store');
        Route::delete('events/{event}/video', [EventController::class, 'destroyVideo'])->name('tenants.events.video.destroy');

        // Le gabarit du billet propre a l'evenement (README ecran 15) : active, il l'emporte sur
        // celui de l'organisation. Ses fonds se deposent comme ceux de l'organisation.
        Route::get('events/{event}/ticket-template', [EventTicketTemplateController::class, 'edit'])->name('tenants.events.ticket-template.edit');
        Route::patch('events/{event}/ticket-template', [EventTicketTemplateController::class, 'update'])->name('tenants.events.ticket-template.update');
        Route::post('events/{event}/ticket-template/files/{file}', [EventTicketTemplateController::class, 'storeFile'])->name('tenants.events.ticket-template.files.store');
        Route::delete('events/{event}/ticket-template/files/{file}', [EventTicketTemplateController::class, 'destroyFile'])->name('tenants.events.ticket-template.files.destroy');

        // La file de verification des preuves (README ecran 18), etape 6.
        Route::get('events/{event}/proofs', [PaymentProofController::class, 'index'])->name('tenants.events.proofs.index');
        Route::get('events/{event}/claims', [GuestClaimController::class, 'index'])->name('tenants.events.claims.index');
        Route::post('events/{event}/claims/{claim}/resolve', [GuestClaimController::class, 'resolve'])->name('tenants.events.claims.resolve');

        // Le jeu de questions projete pendant l'evenement (decision du 2026-12-06,
        // docs/superpowers/specs/2026-12-06-jeu-questions-design.md) : preparation, importation,
        // animation et gagnants.
        Route::get('events/{event}/quiz', [QuizController::class, 'show'])->name('tenants.events.quiz.show');
        Route::put('events/{event}/quiz/settings', [QuizController::class, 'settings'])->name('tenants.events.quiz.settings');
        Route::put('events/{event}/quiz/durations', [QuizController::class, 'durations'])->name('tenants.events.quiz.durations');
        Route::post('events/{event}/quiz/copy', [QuizController::class, 'copy'])->name('tenants.events.quiz.copy');
        Route::post('events/{event}/quiz/rounds', [QuizRoundController::class, 'store'])->middleware('precognitive')->name('tenants.events.quiz.rounds.store');
        Route::put('events/{event}/quiz/rounds/order', [QuizRoundController::class, 'reorder'])->name('tenants.events.quiz.rounds.reorder');
        Route::put('events/{event}/quiz/rounds/{round}', [QuizRoundController::class, 'update'])->middleware('precognitive')->name('tenants.events.quiz.rounds.update');
        Route::delete('events/{event}/quiz/rounds/{round}', [QuizRoundController::class, 'destroy'])->name('tenants.events.quiz.rounds.destroy');
        Route::post('events/{event}/quiz/rounds/{round}/questions', [QuizQuestionController::class, 'store'])->middleware('precognitive')->name('tenants.events.quiz.questions.store');
        Route::put('events/{event}/quiz/questions/{question}', [QuizQuestionController::class, 'update'])->middleware('precognitive')->name('tenants.events.quiz.questions.update');
        Route::delete('events/{event}/quiz/questions/{question}', [QuizQuestionController::class, 'destroy'])->name('tenants.events.quiz.questions.destroy');
        Route::post('events/{event}/quiz/import/preview', [QuizImportController::class, 'preview'])->middleware('throttle:exports')->name('tenants.events.quiz.import.preview');
        Route::post('events/{event}/quiz/import', [QuizImportController::class, 'confirm'])->middleware('throttle:exports')->name('tenants.events.quiz.import.confirm');
        Route::get('events/{event}/quiz/import/template', [QuizImportController::class, 'template'])->middleware('throttle:exports')->name('tenants.events.quiz.import.template');
        Route::get('events/{event}/quiz/host', [QuizHostController::class, 'show'])->name('tenants.events.quiz.host');
        Route::post('events/{event}/quiz/open-next', [QuizHostController::class, 'openNext'])->name('tenants.events.quiz.open-next');
        Route::post('events/{event}/quiz/close', [QuizHostController::class, 'close'])->name('tenants.events.quiz.close');
        Route::post('events/{event}/quiz/reveal', [QuizHostController::class, 'reveal'])->name('tenants.events.quiz.reveal');
        Route::post('events/{event}/quiz/podium', [QuizHostController::class, 'podium'])->name('tenants.events.quiz.podium');
        Route::post('events/{event}/quiz/ranking', [QuizHostController::class, 'ranking'])->name('tenants.events.quiz.ranking');
        Route::post('events/{event}/quiz/end', [QuizHostController::class, 'end'])->name('tenants.events.quiz.end');
        // La partie d'essai (decision du 2026-12-07) : memes ecran et gestes, sur le jeu d'essai.
        Route::post('events/{event}/quiz/rehearsal', [QuizRehearsalController::class, 'store'])->name('tenants.events.quiz.rehearsal.store');
        Route::delete('events/{event}/quiz/rehearsal', [QuizRehearsalController::class, 'destroy'])->name('tenants.events.quiz.rehearsal.destroy');
        Route::get('events/{event}/quiz/rehearsal/cards', [QuizRehearsalController::class, 'cards'])->name('tenants.events.quiz.rehearsal.cards');
        Route::post('events/{event}/quiz/rehearsal/cards/{card}/enter', [QuizRehearsalController::class, 'enter'])->whereNumber('card')->name('tenants.events.quiz.rehearsal.cards.enter');
        Route::get('events/{event}/quiz/rehearsal/host', [QuizHostController::class, 'show'])->name('tenants.events.quiz.rehearsal.host');
        Route::post('events/{event}/quiz/rehearsal/open-next', [QuizHostController::class, 'openNext'])->name('tenants.events.quiz.rehearsal.open-next');
        Route::post('events/{event}/quiz/rehearsal/close', [QuizHostController::class, 'close'])->name('tenants.events.quiz.rehearsal.close');
        Route::post('events/{event}/quiz/rehearsal/reveal', [QuizHostController::class, 'reveal'])->name('tenants.events.quiz.rehearsal.reveal');
        Route::post('events/{event}/quiz/rehearsal/podium', [QuizHostController::class, 'podium'])->name('tenants.events.quiz.rehearsal.podium');
        Route::post('events/{event}/quiz/rehearsal/ranking', [QuizHostController::class, 'ranking'])->name('tenants.events.quiz.rehearsal.ranking');
        Route::post('events/{event}/quiz/rehearsal/end', [QuizHostController::class, 'end'])->name('tenants.events.quiz.rehearsal.end');
        Route::get('events/{event}/quiz/winners', [QuizWinnerController::class, 'index'])->name('tenants.events.quiz.winners');
        Route::post('events/{event}/quiz/awards/{award}/handed-out', [QuizWinnerController::class, 'markHandedOut'])->name('tenants.events.quiz.awards.handed-out');
        Route::post('events/{event}/quiz/players/{player}/release', [QuizWinnerController::class, 'release'])->name('tenants.events.quiz.players.release');
        Route::get('events/{event}/proofs/{proof}/receipt', [PaymentProofController::class, 'receipt'])->name('tenants.events.proofs.receipt');
        Route::post('events/{event}/proofs/{proof}/approve', [PaymentProofController::class, 'approve'])->name('tenants.events.proofs.approve');
        Route::post('events/{event}/proofs/{proof}/reject', [PaymentProofController::class, 'reject'])->name('tenants.events.proofs.reject');

        // Le plan de salle (README ecran 21), etape 6 : placement manuel, en plus de
        // l'attribution automatique jouee a la validation d'une preuve.
        Route::get('events/{event}/seating', [SeatingController::class, 'index'])->name('tenants.events.seating.index');
        Route::post('events/{event}/seating/{registration}/assign', [SeatingController::class, 'assign'])->name('tenants.events.seating.assign');
        // Capacite d'une table precise : les tables n'ont pas toutes la meme taille (decision du
        // 2026-09-29).
        Route::patch('events/{event}/seating/tables/{table}', [SeatingController::class, 'updateTable'])->name('tenants.events.seating.tables.update');
        Route::post('events/{event}/seating/constraints', [SeatingController::class, 'storeConstraint'])->name('tenants.events.seating.constraints.store');
        Route::delete('events/{event}/seating/constraints/{constraint}', [SeatingController::class, 'destroyConstraint'])->name('tenants.events.seating.constraints.destroy');

        // Le controle a l'entree (README ecran 26), etape 7. `entry-control` est le raccourci du
        // menu : il ouvre le scan de l'evenement du jour, ou propose un choix s'il y en a plusieurs.
        Route::get('entry-control', EntryControlController::class)->name('tenants.entry-control');
        // Le mode jeu (decision du 2026-12-07) : lancer l'animation devant la salle sans montrer le reste.
        Route::get('game-mode', QuizModeController::class)->name('tenants.quiz-mode');
        // La tresorerie : les totaux de toute l'organisation (decision du 2026-10-16).
        Route::get('treasury', [TreasuryController::class, 'show'])->name('tenants.treasury');
        Route::get('treasury/export/pdf', [TreasuryController::class, 'exportPdf'])
            ->middleware('throttle:exports')
            ->name('tenants.treasury.export.pdf');
        Route::get('treasury/export/{table}/{format}', [TreasuryController::class, 'exportTable'])
            ->whereIn('table', array_column(TreasuryTable::cases(), 'value'))
            ->whereIn('format', ['excel', 'csv'])
            ->middleware('throttle:exports')
            ->name('tenants.treasury.export.table');
        Route::get('events/{event}/scan', [ScanController::class, 'index'])->name('tenants.events.scan.index');
        Route::post('events/{event}/scan/verify', [ScanController::class, 'verify'])
            ->middleware('throttle:scan')
            ->name('tenants.events.scan.verify');
        // L'ancienne adresse de la page de resultat, encore dans un onglet, un favori ou
        // l'historique : retour a l'ecran de scan plutot qu'un « Method Not Allowed ».
        Route::get('events/{event}/scan/verify', [ScanController::class, 'backToScan']);
        // Entree sans scan : retrouver un invite par sa reference ou son nom, puis valider. Meme
        // limite de debit que le scan, pour qu'une recherche ne serve pas a aspirer la liste.
        Route::get('events/{event}/scan/find', [ScanController::class, 'find'])
            ->middleware('throttle:scan')
            ->name('tenants.events.scan.find');
        Route::post('events/{event}/scan/admit', [ScanController::class, 'admit'])
            ->middleware('throttle:scan')
            ->name('tenants.events.scan.admit');
        Route::get('events/{event}/scan/admit', [ScanController::class, 'backToScan']);
        // Rotation de la cle des billets (SECURITY.md C2) : invalide tous les QR emis, d'ou la
        // re-authentification.
        Route::post('events/{event}/scan/rotate-key', [ScanController::class, 'rotateKey'])
            ->middleware(RequirePassword::class)
            ->name('tenants.events.scan.rotate-key');

        // La base d'inscrits (README ecran 20), etape 9.
        Route::get('events/{event}/registrations', [RegistrationController::class, 'index'])->name('tenants.events.registrations.index');
        Route::post('events/{event}/registrations/{registration}/cancel', [RegistrationController::class, 'cancel'])->name('tenants.events.registrations.cancel');
        // Carte d'invitation a la main (README 2.7) : envoi par l'application, trace d'un partage.
        Route::post('events/{event}/registrations/{registration}/card', [RegistrationCardController::class, 'send'])->name('tenants.events.registrations.card.send');
        Route::post('events/{event}/registrations/{registration}/card/shared', [RegistrationCardController::class, 'shared'])->name('tenants.events.registrations.card.shared');
        // Lien du dossier renvoye a l'invite qui l'a perdu (reservation en cours, preuve rejetee).
        Route::post('events/{event}/registrations/{registration}/resume-link', [RegistrationResumeLinkController::class, 'send'])->name('tenants.events.registrations.resume-link');
        Route::get('events/{event}/registrations/{registration}/history', [RegistrationHistoryController::class, 'show'])->name('tenants.events.registrations.history');
        // Sort du paiement d'une inscription annulee (README 2.11).
        Route::post('events/{event}/registrations/{registration}/refund', [RegistrationController::class, 'refund'])->name('tenants.events.registrations.refund');
        Route::post('events/{event}/registrations/purge', [RegistrationController::class, 'purge'])->name('tenants.events.registrations.purge');
        Route::get('events/{event}/registrations/export/excel', [RegistrationController::class, 'exportExcel'])
            ->middleware('throttle:exports')
            ->name('tenants.events.registrations.export.excel');
        Route::get('events/{event}/registrations/export/csv', [RegistrationController::class, 'exportCsv'])
            ->middleware('throttle:exports')
            ->name('tenants.events.registrations.export.csv');
        Route::get('events/{event}/registrations/export/pdf', [RegistrationController::class, 'exportPdf'])
            ->middleware('throttle:exports')
            ->name('tenants.events.registrations.export.pdf');
        Route::get('events/{event}/registrations/export/checklists', [RegistrationController::class, 'exportChecklists'])
            ->middleware('throttle:exports')
            ->name('tenants.events.registrations.export.checklists');

        // Les reglages de l'evenement (README ecran 24) : rappels et regles.
        Route::get('events/{event}/settings', [EventSettingsController::class, 'edit'])->name('tenants.events.settings.edit');
        Route::patch('events/{event}/settings', [EventSettingsController::class, 'update'])->name('tenants.events.settings.update');

        // Les rapports post-evenement (README ecran 22), etape 9.
        Route::get('events/{event}/report', [ReportController::class, 'show'])->name('tenants.events.report.show');
        Route::get('events/{event}/report/export/pdf', [ReportController::class, 'exportPdf'])
            ->middleware('throttle:exports')
            ->name('tenants.events.report.export.pdf');

        // Le rapprochement du releve (README ecran 19), etape 9.
        Route::get('events/{event}/reconciliation', [ReconciliationController::class, 'index'])->name('tenants.events.reconciliation.index');
        Route::post('events/{event}/reconciliation/import', [ReconciliationController::class, 'import'])
            ->middleware('throttle:exports')
            ->name('tenants.events.reconciliation.import');
        Route::post('events/{event}/reconciliation/lines/{line}/resolve', [ReconciliationController::class, 'resolve'])
            ->name('tenants.events.reconciliation.resolve');
    });
