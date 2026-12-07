# Jeu de questions projete : plan de mise en oeuvre

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Un jeu de questions par evenement, saisi ou importe dans le back-office, anime en direct sur un ecran projete, joue par les invites presents depuis leur telephone, avec un gagnant tire au sort par question.

**Architecture:** Donnees dans la base de l'organisation (`database/migrations/tenant/`), logique dans des Actions (`app/Actions/Quiz/`), machine a etats au serveur (`QuizPhase`). Le direct passe par Laravel Reverb (evenements `ShouldBroadcastNow` sur un canal public par jeu) ; les reponses et la lecture d'etat par des requetes classiques limitees. Pages Inertia React pour l'editeur, l'ecran projete, les gagnants et la page de l'invite.

**Tech Stack:** Laravel 13, Inertia React TypeScript, `laravel/reverb`, `laravel-echo` + `pusher-js`, `maatwebsite/excel`, `@zxing/browser`, shadcn/ui, TanStack Table, PHPUnit (classes `Tests\TestCase`, methodes `test_...` en francais), Vitest.

**Spec:** `docs/superpowers/specs/2026-12-06-jeu-questions-design.md` (a lire avant chaque tache).

## Global Constraints

- Aucun test lance sans l'accord explicite du proprietaire du projet, redemande avant chaque execution (memoire `never-run-tests`). Les etapes « lancer » se font apres cet accord ; jamais deux series en parallele.
- Commit seulement quand le proprietaire le demande ; les etapes « commit » preparent le message.
- Aucun emoji, aucun tiret cadratin, dans le code, les textes et les commits.
- Textes affiches dans `lang/fr` et `lang/en` dans le meme changement ; nouveau groupe `quiz` ajoute a `HandleInertiaRequests::TranslationGroups`. Le mot « tenant » n'apparait jamais a l'ecran.
- Tables dans `database/migrations/tenant/`, sans `tenant_id`. Migrations portables SQLite et PostgreSQL.
- Duree d'une question : 20 s par defaut, de 5 a 120. Tolerance de cloture : 2 s apres `closes_at`.
- Jeton d'appareil : 32 octets aleatoires, seule l'empreinte SHA-256 est en base, cookie httpOnly limite au chemin `/e/{jeton}/quiz`.
- Canal Reverb : `quiz.{tenant_id}.{quiz_id}`, public. Aucune charge utile ne porte `is_correct` avant la revelation.
- Limiteurs : `quiz-join` 10/min par billet plus IP ; `quiz-answer` 30/min par jeton d'appareil ; `quiz-state` 60/min par jeton d'appareil. Aucune limite par IP seule. Routes du jeu hors de `public-link`.
- Un seul gagnant par question, tire au sort parmi les reponses justes ; un invite peut gagner plusieurs fois ; personne de juste : pas de gagnant, aucun report.
- Choix multiple : tout ou rien. Vrai et Faux sont deux options ordinaires.
- Jouer exige une arrivee (`ticket_arrivals`) quand `quizzes.requires_arrival` (vrai par defaut).
- Permissions `quiz.manage` et `quiz.host` (domaine `Quiz`) ; Proprietaire les deux, Hotesse `quiz.host` d'office.
- Ecrans relies a la navigation dans le meme changement (menu de l'evenement, page du billet).

## Review Focus

1. **Un invite rejoint en pleine question** : il doit voir la question en cours et le temps restant, pas l'attente. Test dans la tache 8 (`test_l_etat_d_un_joueur_qui_arrive_en_cours_de_question_porte_la_question_ouverte`).
2. **L'ecran projete est recharge en pleine partie** (onglet ferme, ordinateur redemarre) : il reprend la phase et la question courantes depuis le serveur. Test dans la tache 6 (`test_la_page_d_animation_reprend_la_phase_et_la_question_courantes`).
3. **Deux onglets d'animation cliquent « Tirer » en meme temps** : un seul tirage. Test dans la tache 7 (`test_un_second_tirage_sur_la_meme_question_est_refuse`).
4. **L'inscription d'un joueur est annulee pendant la partie** : ses reponses suivantes sont refusees et il ne peut plus etre tire. Test dans la tache 7 (`test_un_joueur_dont_l_inscription_est_annulee_n_est_pas_tire`) et la tache 9.
5. **On modifie une question deja jouee** : refuse, pour que le journal du tirage reste vrai. Test dans la tache 3 (`test_une_question_deja_jouee_ne_se_modifie_ni_ne_se_supprime`).

---

### Task 1: Modele de donnees, enums, permissions

**Files:**
- Create: `app/Enums/QuizPhase.php`, `app/Enums/QuizQuestionType.php`
- Create: `database/migrations/tenant/2026_12_07_100000_create_quiz_tables.php` (les sept tables du spec, section « Donnees »)
- Create: `app/Models/{Quiz,QuizRound,QuizQuestion,QuizOption,QuizPlayer,QuizAnswer,QuizDraw}.php` et leurs factories
- Modify: `app/Enums/TenantPermission.php`, `app/Enums/TenantPermissionDomain.php`, `app/Enums/StarterProfile.php` (Host : ajouter `QuizHost`), `lang/{fr,en}/permissions.php`
- Test: `tests/Feature/Quiz/QuizModelTest.php`

**Interfaces:**
- Produces: `enum QuizPhase: string { Idle='idle'; Open='open'; Closed='closed'; Revealed='revealed'; Drawn='drawn'; Ended='ended' }`
- Produces: `enum QuizQuestionType: string { Single='single'; Multiple='multiple'; TrueFalse='true_false' }`
- Produces: `TenantPermission::QuizManage = 'quiz.manage'`, `TenantPermission::QuizHost = 'quiz.host'`, `TenantPermissionDomain::Quiz = 'quiz'`
- Produces: `Event::quiz(): HasOne`, `Quiz::forEvent(Event $event): Quiz` (cree au besoin), `QuizQuestion::isPlayed(): bool`, `QuizQuestion::correctOptionIds(): array<int,int>` (tries), `QuizQuestion::DefaultDuration = 20`, `MinDuration = 5`, `MaxDuration = 120`, `Quiz::GraceSeconds = 2`
- Produces: factories avec etats `QuizQuestion::factory()->single()|multiple()|trueFalse()`, `QuizPlayer::factory()->forTicket(Ticket $t)`

- [ ] **Step 1: Ecrire les tests**
  - `test_un_billet_ne_joue_qu_une_fois_par_jeu` : deux `QuizPlayer` pour le meme `ticket_id` et `quiz_id` leve `UniqueConstraintViolationException`.
  - `test_un_joueur_ne_repond_qu_une_fois_par_question` : meme contrainte sur `quiz_answers(quiz_player_id, quiz_question_id)`.
  - `test_une_question_n_a_qu_un_tirage` : contrainte unique `quiz_draws.quiz_question_id`.
  - `test_le_profil_hotesse_porte_quiz_host` : `StarterProfile::Host->permissionValues()` contient `'quiz.host'` et pas `'quiz.manage'`.
  - `test_la_synchronisation_donne_quiz_host_aux_hotesses_existantes` : apres `tenants:sync-permissions`, le profil Hotesse d'une organisation creee avant porte `quiz.host`.
  - `test_supprimer_une_inscription_supprime_ses_joueurs_et_reponses` (cle etrangere `cascadeOnDelete` depuis `tickets`).
- [ ] **Step 2: Lancer (apres accord) et constater l'echec** : `php artisan test tests/Feature/Quiz/QuizModelTest.php`, attendu : echecs « table quizzes inexistante ».
- [ ] **Step 3: Ecrire enums, migration, modeles, factories, permissions et traductions.** `quizzes.event_id` unique, `requires_arrival` vrai par defaut, `phase` defaut `idle`. `quiz_draws.handed_out_at` (nullable) pour la case « lot remis » de la tache 10. `selected_option_ids` en json, ecrit trie.
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : tables, enums et permissions quiz.manage et quiz.host`

### Task 2: Lecture des imports (texte et Excel)

**Files:**
- Create: `app/Support/Quiz/QuizImportRow.php` (objet : `round`, `prompt`, `type`, `options` [`label`,`text`,`isCorrect`], `durationSeconds`, `errors` liste de cles de traduction, `line`)
- Create: `app/Support/Quiz/QuizTextParser.php`, `app/Support/Quiz/QuizSpreadsheetParser.php`
- Create: `app/Exports/QuizTemplateExport.php` (modele vide)
- Test: `tests/Unit/Quiz/QuizTextParserTest.php`, `tests/Feature/Quiz/QuizSpreadsheetParserTest.php`, fixture `tests/Fixtures/quiz/series.txt` (les quatre series avec reponses, telles que transmises)

**Interfaces:**
- Produces: `QuizTextParser::parse(string $text): array<int, QuizImportRow>`
- Produces: `QuizSpreadsheetParser::parse(UploadedFile $file): array<int, QuizImportRow>`
- Produces: `QuizTemplateExport` (en-tetes exacts : `Manche`, `Question`, `Type`, `A`, `B`, `C`, `D`, `Bonnes reponses`, `Duree (s)`)

Regles du texte (spec, « Importation ») : une ligne non numerotee hors question ouvre une manche ; `N.` ouvre une question ; `A.` a `D.` ou `Vrai`/`Faux` sont des options ; `*` en fin d'option (espaces tolerees) la marque juste. Type : options Vrai/Faux donne `true_false` ; plus d'une `*` donne `multiple` ; sinon `single`. Duree absente : 20.

- [ ] **Step 1: Ecrire les tests**
  - `test_les_quatre_series_donnent_quatre_manches_de_dix_questions` (fixture) : 40 lignes, manches `Quiz biblique – Connaissance générale`, `Les profondeurs des Écritures`, `Au-delà de la connaissance`, `Les mystères et les profondeurs de la Parole`.
  - `test_une_seule_etoile_donne_un_choix_unique` : serie 1 Q1, type `single`, option C `Nathan` juste.
  - `test_plusieurs_etoiles_donnent_un_choix_multiple` : serie 1 Q7, juste = B, C, D.
  - `test_vrai_faux_est_reconnu` : serie 1 Q9, type `true_false`, `Faux` juste.
  - `test_une_etoile_au_milieu_d_une_option_est_signalee` : serie 3 Q6 D (`donné*`) porte l'erreur `quiz.import.errors.star_inside`.
  - `test_une_question_sans_bonne_reponse_est_signalee` : erreur `quiz.import.errors.no_correct`.
  - `test_un_choix_unique_marque_deux_fois_reste_un_choix_multiple_annonce` : pour Excel, type `choix unique` avec `B, C` donne `quiz.import.errors.single_with_many`.
  - Excel : `test_le_modele_relu_vide_ne_donne_aucune_ligne`, `test_une_ligne_excel_complete_est_lue` (type `choix multiple`, `B, C, D`, duree 30), `test_un_type_inconnu_est_signale`.
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL classe introuvable.**
- [ ] **Step 3: Ecrire les deux lecteurs et le modele.** Le lecteur Excel passe par `Excel::toArray()` ; types acceptes sans accents ni casse (`normalizeForSearch` cote serveur : `Str::ascii` + minuscules).
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : lecture des questions collees ou importees d'Excel`

### Task 3: Editeur du back-office

**Files:**
- Create: `app/Policies/QuizPolicy.php`, `app/Http/Controllers/Events/QuizController.php`, `app/Http/Controllers/Events/QuizRoundController.php`, `app/Http/Controllers/Events/QuizQuestionController.php`
- Create: `app/Http/Requests/Quiz/{SaveQuizRoundRequest,SaveQuizQuestionRequest,UpdateQuizSettingsRequest}.php`
- Create: `app/Actions/Quiz/SaveQuizQuestion.php`
- Modify: `routes/events.php` (groupe `{tenant}`, a cote des reclamations), `resources/js/components/events/event-actions-menu.tsx` (lien `event-quiz`)
- Create: `resources/js/pages/events/quiz.tsx`, `resources/js/components/quiz/{quiz-round-list,quiz-question-form}.tsx`, `resources/js/types/quiz.ts`, `lang/{fr,en}/quiz.php`
- Test: `tests/Feature/Quiz/QuizEditorTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: routes `tenants.events.quiz.show` (GET `events/{event}/quiz`), `tenants.events.quiz.settings` (PUT), `tenants.events.quiz.rounds.{store,update,destroy,reorder}`, `tenants.events.quiz.questions.{store,update,destroy}` ; Precognition sur les questions et manches.
- Produces: `QuizPolicy::manage(User, Quiz): bool` (`quiz.manage`), `QuizPolicy::host(User, Quiz): bool` (`quiz.host`).
- Produces: `SaveQuizQuestion::handle(QuizRound $round, array $data, ?QuizQuestion $question = null): QuizQuestion` ; refuse (`ValidationException`) toute question jouee.
- Produces type TS `QuizEditorProps` (manches, questions, options avec `isCorrect`, `isPlayed`, reglage `requiresArrival`, `isSample: false`).

- [ ] **Step 1: Ecrire les tests**
  - Autorisation par route : Proprietaire 200 ; membre sans `quiz.manage` 403 ; organisation tierce 404 ; Hotesse (avec `quiz.host` seulement) 403 sur l'ecriture.
  - `test_un_choix_unique_exige_exactement_une_bonne_reponse`, `test_un_choix_multiple_exige_au_moins_une_bonne_reponse`, `test_la_duree_est_bornee_de_5_a_120_secondes`.
  - `test_une_question_deja_jouee_ne_se_modifie_ni_ne_se_supprime` (Review Focus 5).
  - `test_les_manches_se_reordonnent`.
  - `test_le_menu_de_l_evenement_mene_au_jeu` : la prop de l'index des evenements porte le lien, ou test Vitest sur `event-actions-menu` (cle `event-quiz` visible avec `can('quiz.manage')` ou `can('quiz.host')`).
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL route inexistante.**
- [ ] **Step 3: Ecrire policy, requetes, action, controleurs, routes et pages.** Formulaires `useForm`, champs obligatoires signales (`<Label required>`), suppressions confirmees.
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.** Plus `npm run types` et `vp fmt`.
- [ ] **Step 5: Commit** `Jeu de questions : editeur des manches et des questions`

### Task 4: Importation avec apercu

**Files:**
- Create: `app/Actions/Quiz/ImportQuizQuestions.php`, `app/Http/Controllers/Events/QuizImportController.php`, `app/Http/Requests/Quiz/{PreviewQuizImportRequest,ConfirmQuizImportRequest}.php`
- Create: `resources/js/components/quiz/quiz-import-dialog.tsx`
- Test: `tests/Feature/Quiz/QuizImportTest.php`

**Interfaces:**
- Consumes: `QuizTextParser`, `QuizSpreadsheetParser`, `QuizTemplateExport` (Task 2), `SaveQuizQuestion` (Task 3).
- Produces: routes `tenants.events.quiz.import.preview` (POST, texte ou fichier, renvoie les `QuizImportRow` en prop flash), `tenants.events.quiz.import.confirm` (POST), `tenants.events.quiz.import.template` (GET, xlsx), toutes `throttle:exports`.
- Produces: `ImportQuizQuestions::handle(Quiz $quiz, array<int,QuizImportRow> $rows): int` (nombre ajoute) ; manche retrouvee par nom ou creee ; ajoute, n'ecrase jamais ; refuse tout le lot si une ligne porte une erreur.

L'apercu ne garde rien en base : la confirmation renvoie le texte ou le fichier, relu de nouveau au serveur (pas de confiance dans les lignes renvoyees par le client).

- [ ] **Step 1: Ecrire les tests** : `test_l_apercu_n_enregistre_rien`, `test_la_confirmation_ajoute_les_quarante_questions`, `test_un_second_import_ajoute_sans_ecraser`, `test_un_lot_avec_une_erreur_n_ajoute_rien`, `test_le_modele_se_telecharge`, autorisation (`quiz.manage`, 404 tiers), `test_l_import_compte_dans_la_limite_des_exports`.
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Ecrire action, controleur, requetes et dialogue** (onglets « Coller le texte » et « Fichier Excel », tableau d'apercu avec erreurs par ligne).
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : importation par collage ou fichier Excel, avec apercu`

### Task 5: Reverb, configuration et exploitation

**Files:**
- Install: `composer require laravel/reverb`, `php artisan reverb:install` (accepte la publication de `config/reverb.php` et `config/broadcasting.php`), `npm install laravel-echo pusher-js`
- Create: `resources/js/lib/echo.ts` (instance Echo unique, configuree par `VITE_REVERB_*`)
- Modify: `routes/channels.php` (canal public, rien a autoriser), `.env.example` (`BROADCAST_CONNECTION=reverb`, `REVERB_*`, `VITE_REVERB_*`), `app/Http/Middleware/SetSecurityHeaders.php:112` (ajouter l'origine `wss://` de Reverb a `connect-src`, lue de la configuration), `app/Providers/HealthServiceProvider.php` (controle `ReverbCheck`), `docker-compose.prod.yml` (service `reverb`, meme image que `app`, commande `php artisan reverb:start --host=0.0.0.0 --port=8080`, `restart: unless-stopped`), `docs/conteneurisation.md` (bloc nginx `location /app` avec `Upgrade` et `Connection`), `lang/{fr,en}/console.php` (libelle du controle)
- Create: `app/Support/Health/ReverbCheck.php`
- Test: `tests/Feature/SecurityHeadersTest.php` (ajout), `tests/Feature/Console/ReverbHealthTest.php`

**Interfaces:**
- Produces: `echo(): Echo` dans `resources/js/lib/echo.ts` ; `config('reverb.apps.apps.0')` lu par `SetSecurityHeaders`.

- [ ] **Step 1: Ecrire les tests** : `test_la_csp_autorise_le_serveur_temps_reel_et_rien_d_autre` (l'origine `wss://` reglee figure dans `connect-src`, aucune autre ajoutee) ; `test_le_controle_reverb_echoue_quand_le_serveur_ne_repond_pas` (`Http::fake` ou socket injoignable).
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Installer et configurer.**
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.** Verifier `php artisan reverb:start` en local et une connexion depuis le navigateur.
- [ ] **Step 5: Commit** `Temps reel : Laravel Reverb, CSP, controle de sante et service de production`

### Task 6: Animation : machine a etats et diffusion

**Files:**
- Create: `app/Actions/Quiz/HostQuiz.php`
- Create: `app/Events/Quiz/{QuizQuestionOpened,QuizQuestionClosed,QuizAnswerRevealed,QuizWinnerDrawn,QuizEnded,QuizAnswerCountChanged}.php` (`ShouldBroadcastNow`, canal `new Channel("quiz.{$tenantId}.{$quizId}")`)
- Create: `app/Support/Quiz/QuizStatePresenter.php`
- Create: `app/Http/Controllers/Events/QuizHostController.php`
- Modify: `routes/events.php`
- Test: `tests/Feature/Quiz/HostQuizTest.php`

**Interfaces:**
- Consumes: Tasks 1, 5.
- Produces: `HostQuiz::openNext(Quiz $quiz, User $actor): QuizQuestion` (question suivante non jouee, dans l'ordre manche puis position ; pose `played_at`, `opened_at`, `closes_at = now + duree`, phase `open`)
- Produces: `HostQuiz::close(Quiz, User): void` (phase `closed`, `closes_at = now` si plus tot), `HostQuiz::reveal(Quiz, User): void` (refuse si `now < closes_at` et pas clos), `HostQuiz::end(Quiz, User): void`. Tout geste hors de sa phase leve `QuizPhaseException` (message traduit).
- Produces: `QuizStatePresenter::forScreen(Quiz $quiz): array` et `::forPlayer(Quiz $quiz, ?QuizPlayer $player): array` ; forme : `phase`, `serverNow` (ISO), `question` (`id`, `prompt`, `type`, `options` [`id`,`label`,`text`], `closesAt`, `roundName`, `position`, `total`), `correctOptionIds` (present seulement des `revealed`), `correctCount`, `winner` (`name`, `tableNumber`) ou null.
- Produces: routes `tenants.events.quiz.host` (GET, page `events/quiz-host`), `tenants.events.quiz.{open-next,close,reveal,end}` (POST), toutes sous `QuizPolicy::host`.
- Produces: `QuizAnswerCountChanged` diffuse au plus une fois par seconde par jeu (`Cache::add` d'une cle de 1 s).

- [ ] **Step 1: Ecrire les tests** (`Event::fake` sur les evenements diffuses)
  - `test_lancer_ouvre_la_premiere_question_non_jouee_et_la_diffuse`
  - `test_aucune_charge_utile_ne_porte_la_bonne_reponse_avant_la_revelation` : serialiser `broadcastWith()` de `QuizQuestionOpened` et `forPlayer` en phase `open` et `closed` ; `is_correct`, `isCorrect` et `correctOptionIds` absents.
  - `test_on_ne_lance_pas_une_question_pendant_qu_une_autre_est_ouverte`
  - `test_reveler_avant_la_cloture_est_refuse`
  - `test_la_page_d_animation_reprend_la_phase_et_la_question_courantes` (Review Focus 2)
  - `test_le_canal_porte_l_organisation_et_le_jeu`
  - autorisation : Hotesse 200 ; Lecture 403 ; tiers 404 ; evenement cloture : lancer refuse.
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Ecrire action, evenements, presentateur, controleur et routes.** Journal d'activite pour chaque geste.
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : animation, etats et diffusion en direct`

### Task 7: Tirage au sort

**Files:**
- Create: `app/Actions/Quiz/DrawQuizWinner.php`
- Modify: `app/Http/Controllers/Events/QuizHostController.php`, `routes/events.php` (`tenants.events.quiz.draw`, POST)
- Test: `tests/Feature/Quiz/DrawQuizWinnerTest.php`

**Interfaces:**
- Consumes: Task 6 (`QuizPhase::Revealed`), `QuizWinnerDrawn`.
- Produces: `DrawQuizWinner::handle(Quiz $quiz, User $actor): QuizDraw` : sous `Cache::lock("quiz-draw:{$quiz->id}")`, eligibles = reponses `is_correct` de la question courante dont l'inscription est encore confirmee ; `random_int(0, n-1)` ; `QuizDraw` cree (gagnant null si n = 0) ; phase `drawn` ; diffuse `QuizWinnerDrawn` ; journal (question, `eligible_count`, gagnant, acteur).

- [ ] **Step 1: Ecrire les tests**
  - `test_le_gagnant_est_pris_parmi_les_reponses_justes` (trois justes, deux fausses, sur 20 tirages en transactions annulees le gagnant est toujours juste).
  - `test_personne_de_juste_donne_un_tirage_sans_gagnant` (`winner_player_id` null, `eligible_count` 0, la question suivante n'a qu'un gagnant possible : aucun report).
  - `test_un_gagnant_precedent_peut_gagner_de_nouveau`.
  - `test_un_second_tirage_sur_la_meme_question_est_refuse` (Review Focus 3).
  - `test_un_joueur_dont_l_inscription_est_annulee_n_est_pas_tire` (Review Focus 4).
  - `test_tirer_avant_la_revelation_est_refuse`, `test_le_tirage_est_journalise`.
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Ecrire l'action et la route.**
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : tirage au sort d'un gagnant par question`

### Task 8: L'invite rejoint la partie

**Files:**
- Create: `app/Actions/Quiz/JoinQuiz.php`, `app/Http/Controllers/Public/QuizController.php`, `app/Support/Quiz/QuizDeviceCookie.php`
- Modify: `routes/public.php` (hors `public-link`), `app/Providers/AppServiceProvider.php` (limiteurs `quiz-join`, `quiz-state`), `app/Http/Controllers/Public/TicketController.php` (prop `quizUrl` quand un jeu existe et n'est pas termine), `resources/js/pages/public/ticket-show.tsx` (bouton « Jouer »)
- Test: `tests/Feature/Quiz/JoinQuizTest.php`

**Interfaces:**
- Consumes: `Ticket::shareSignature()`, `TicketToken::verify()` et la resolution de `ScanTicket::resolveTicket()` (a extraire en `App\Support\TicketResolver::fromToken(Event, string): ?Ticket`, reutilise par `ScanTicket` sans changer son comportement).
- Produces: routes `public.quiz.show` (GET `/e/{token}/quiz`), `public.quiz.join` (POST, `ticket` + `signature` du lien du billet, ou `qr` jeton du billet imprime, `throttle:quiz-join`), `public.quiz.state` (GET, `throttle:quiz-state`).
- Produces: `JoinQuiz::handle(Quiz $quiz, Ticket $ticket): string` (jeton d'appareil en clair, une seule fois) ; leve `QuizJoinRefused` avec motif `not_arrived`, `already_bound`, `not_confirmed`, `ended`.
- Produces: `QuizDeviceCookie::player(Request, Quiz): ?QuizPlayer`, `::attach(Response, Event, string $token)`.
- Produces: `HostQuiz::releasePlayer(QuizPlayer, User): void` (pose `released_at`, efface l'empreinte) pour la tache 10.

- [ ] **Step 1: Ecrire les tests**
  - `test_un_billet_entre_rejoint_par_le_lien_de_son_billet` (cookie httpOnly pose, chemin `/e/{jeton}/quiz`).
  - `test_un_billet_imprime_rejoint_par_son_qr`.
  - `test_un_billet_non_entre_est_refuse_avec_un_message_utile` ; `test_sans_exigence_d_arrivee_un_billet_confirme_rejoint`.
  - `test_un_billet_deja_lie_a_un_autre_telephone_est_refuse` ; `test_un_joueur_libere_peut_rejoindre_depuis_un_autre_telephone`.
  - `test_une_signature_alteree_ou_un_billet_d_un_autre_evenement_recoit_404`.
  - `test_l_etat_d_un_joueur_qui_arrive_en_cours_de_question_porte_la_question_ouverte` (Review Focus 1).
  - `test_la_page_du_billet_propose_de_jouer_quand_un_jeu_existe`.
  - `test_rejoindre_est_limite` (11e essai : 429 avec message utile).
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Ecrire action, cookie, extraction du resolveur, controleur, routes, limiteurs.** Rejouer `tests/Feature/Scan` (apres accord) : l'extraction ne change rien au scan.
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : un billet entre rejoint la partie depuis son telephone`

### Task 9: Repondre et lire son resultat

**Files:**
- Create: `app/Actions/Quiz/SubmitQuizAnswer.php`, `app/Http/Requests/Quiz/SubmitQuizAnswerRequest.php`
- Modify: `app/Http/Controllers/Public/QuizController.php`, `routes/public.php` (`public.quiz.answer` POST `throttle:quiz-answer`, `public.quiz.result` GET `throttle:quiz-state`), `app/Providers/AppServiceProvider.php` (`quiz-answer`)
- Test: `tests/Feature/Quiz/SubmitQuizAnswerTest.php`

**Interfaces:**
- Consumes: `QuizDeviceCookie::player()`, `QuizStatePresenter::forPlayer()`, `QuizAnswerCountChanged`.
- Produces: `SubmitQuizAnswer::handle(QuizPlayer $player, QuizQuestion $question, array<int,int> $optionIds): QuizAnswer` ; acceptee si phase `open` ou (`closed` et `now <= closes_at + 2 s`) ; `is_correct` = egalite exacte des ensembles tries ; rejeu : renvoie la reponse existante.
- Produces: resultat `{ answered: bool, correct: bool|null, won: bool }`, disponible a partir de `revealed` (`won` a partir de `drawn`).

- [ ] **Step 1: Ecrire les tests**
  - `test_une_reponse_avant_la_cloture_est_acceptee`, `test_une_reponse_dans_les_deux_secondes_de_tolerance_est_acceptee`, `test_une_reponse_au_dela_est_refusee` (`travelTo`).
  - `test_choix_multiple_la_combinaison_exacte_est_juste` ; `test_une_case_en_trop_ou_en_moins_est_fausse`.
  - `test_une_option_d_une_autre_question_est_refusee` ; `test_un_second_envoi_ne_change_pas_la_reponse`.
  - `test_sans_cookie_d_appareil_la_reponse_est_refusee` ; `test_un_joueur_dont_l_inscription_est_annulee_ne_repond_plus`.
  - `test_le_resultat_n_est_pas_lisible_avant_la_revelation`.
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Ecrire action, requete, routes et limiteur.**
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.**
- [ ] **Step 5: Commit** `Jeu de questions : reponses des invites et resultat personnel`

### Task 10: Ecrans de l'animateur et de l'invite, gagnants

**Files:**
- Create: `resources/js/pages/events/quiz-host.tsx`, `resources/js/pages/events/quiz-winners.tsx`, `resources/js/pages/public/quiz.tsx`
- Create: `resources/js/components/quiz/{quiz-countdown,quiz-draw-reel,quiz-host-controls,quiz-option-picker,quiz-join-panel}.tsx`, `resources/js/hooks/use-quiz-channel.ts`, `resources/js/lib/quiz-clock.ts`
- Create: `app/Http/Controllers/Events/QuizWinnerController.php` (liste paginee serveur `ListPage`, `markHandedOut` qui pose `quiz_draws.handed_out_at`, `release`)
- Modify: `routes/events.php`, `lang/{fr,en}/quiz.php`
- Test: `resources/js/lib/quiz-clock.test.ts`, `resources/js/components/quiz/quiz-option-picker.test.tsx`, `tests/Feature/Quiz/QuizWinnersTest.php`

**Interfaces:**
- Consumes: `QuizStatePresenter` (forme ci-dessus), routes des taches 6 a 9, `echo()`.
- Produces: `useQuizChannel(tenantId: number, quizId: number, onState: (s: QuizState) => void): { connected: boolean }` : s'abonne, et a chaque (re)connexion relit l'etat par `GET` ; a la revelation, le telephone attend `Math.random() * 1000` ms avant de demander son resultat.
- Produces: `remainingMs(closesAt: string, serverNow: string, receivedAt: number, now: number): number` dans `quiz-clock.ts` (corrige le decalage d'horloge, jamais negatif).

Ecran projete : couleurs de la marque, QR permanent du lien `public.quiz.show` (genere au serveur, `TicketQrCode::dataUri`), compte a rebours, nombre de reponses, barre de commandes masquable (raccourcis clavier : espace lance ou avance, `R` revele, `T` tire, `H` masque la barre). Defilement du tirage : animation de presentation seulement (gagnant deja connu), coupee sous `prefers-reduced-motion`. Evenement sans tables : nom seul.

Page de l'invite : etats attente, question, reponse enregistree, resultat, gagne, fin, hors connexion, refus (avec motif traduit). Mobile d'abord, cibles de 44 px, `data-test` sur chaque element.

- [ ] **Step 1: Ecrire les tests**
  - `quiz-clock` : decalage positif et negatif, resultat jamais negatif.
  - `quiz-option-picker` : choix unique remplace la selection ; choix multiple cumule ; bouton valider inactif sans selection.
  - `QuizWinnersTest` : liste par question avec nom, reference, table ; `test_marquer_un_lot_remis_se_journalise` ; `test_liberer_un_joueur_se_journalise` ; autorisation `quiz.host`, 404 tiers.
- [ ] **Step 2: Lancer (apres accord), attendu : FAIL.**
- [ ] **Step 3: Ecrire pages, composants, hook et controleur.** Lien « Gagnants » depuis l'ecran d'animation et le menu de l'evenement.
- [ ] **Step 4: Lancer (apres accord), attendu : PASS.** Plus `npm run types`, `vp fmt`, `npm run build`. Verification a l'ecran (skill `run`) : un onglet animateur, deux onglets invites, une question de chaque type jusqu'au tirage.
- [ ] **Step 5: Commit** `Jeu de questions : ecran projete, page de l'invite et liste des gagnants`

### Task 11: Parcours de bout en bout et documents

**Files:**
- Create: `e2e/quiz.spec.ts`
- Modify: `CLAUDE.md` (section « Jeu de questions », lignes de limiteurs, paquets Reverb)
- Propose (ne pas ecrire sans accord) : texte du `README.md` (ecran et regles), verification de `lang/{fr,en}/legal.php` sur les donnees des invites (reponses au jeu)

- [ ] **Step 1: Ecrire `e2e/quiz.spec.ts`** : importer la serie 1 par collage, ouvrir l'ecran d'animation, faire rejoindre deux invites entres (contextes navigateur separes), repondre juste et faux, reveler, tirer : le gagnant affiche est l'invite qui a repondu juste.
- [ ] **Step 2: Lancer (apres accord) `npm run test:e2e -- quiz`, attendu : PASS.**
- [ ] **Step 3: Mettre a jour `CLAUDE.md` ; presenter au proprietaire le texte propose pour `README.md` et attendre sa validation.**
- [ ] **Step 4: Commit** `Jeu de questions : parcours de bout en bout et documentation`
