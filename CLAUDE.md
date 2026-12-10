# Instructions de developpement — Convive

Ce fichier est lu automatiquement a chaque session. Il fixe les regles a respecter en
permanence. La specification fonctionnelle complete (regles metier, ecrans, modele SaaS) est
dans **`README.md`** : la lire avant toute implementation, et s'y referer plutot que de
deviner un comportement.

Maquette interactive de reference : **`Convive.dc.html`** (prototype, donnees factices).

---

## Suivre la logique, signaler ce qui ne colle pas

Consigne du proprietaire du projet (2026-10-04) : « il faut suivre la logique dans tout ce que je te
dis et me le dire quand quelque chose ne colle pas pour que je tranche ».

- Avant d'executer une demande, la confronter aux decisions deja prises (ce fichier, `README.md`,
  `SECURITY.md`) et a ce que le code fait reellement.
- Une demande large (« partout », « tous les autres ») se decompose d'abord : lister les cas
  concernes, signaler ceux qui heurtent une decision ou n'ont pas le meme sens, et attendre sa
  decision sur ceux-la avant de toucher au code.
- Ce qui ne colle pas se dit clairement, avec ce que chaque option implique ; le proprietaire
  tranche, jamais un choix fait en silence.

---

## Pile imposee

- **Laravel 13** avec **React integre via Inertia.js** et TypeScript. Pas d'API REST separee
  pour le back-office : les controleurs rendent des pages Inertia.
- **Vite** pour le bundling, **Tailwind CSS** pour le style.
- **PostgreSQL** (MySQL 8 accepte si l'hebergement l'impose), `tenant_id` sur chaque table
  metier. **Production : PostgreSQL** ; SQLite reste le moteur du developpement et des tests, voir
  la section « Base de donnees » plus bas.
- **PWA** pour le parcours invite et l'ecran de scan : service worker, file locale,
  synchronisation au retour du reseau.
- **Queues Laravel** (Redis) et `schedule:run` pour les taches planifiees : purges, envois
  programmes, rappels, expiration des reservations et des liens de liste d'attente.
- **Stockage** S3-compatible via `Storage`, URL signees expirantes. Aucun fichier sensible
  servi depuis `public/`.
- **Auth** Fortify ou Breeze adapte a Inertia, TOTP pour la 2FA, sessions en cookie httpOnly.
- **Envois** Mail Laravel (Resend ou SES) et WhatsApp Business API derriere une interface
  dediee, pour rester remplacable.
- **Exports** `maatwebsite/excel` pour le XLSX, rendu HTML vers PDF pour billets, recus et
  listes de controle.
- **Temps reel** Laravel Reverb (decision du 2026-12-06, jeu de questions), cote navigateur
  `laravel-echo` et `pusher-js` (`resources/js/lib/echo.ts`). Service `reverb` en production.

---

## Composants d'interface : reutiliser, ne pas reecrire

Aucune primitive d'interface ne doit etre codee a la main.

- Base : **shadcn/ui** (Radix UI plus Tailwind), installe composant par composant avec son CLI.
  Couvre bouton, champ, zone de texte, select, case a cocher, interrupteur, onglets, dialogue,
  infobulle, menu deroulant, notification, tableau, badge, calendrier.
- Icones : **lucide-react**. Aucune icone dessinee a la main en SVG.
- Tableaux de donnees : **TanStack Table** (`@tanstack/react-table`) pour tout tableau du
  back-office : base d'inscrits, file de preuves, lignes de releve, factures, journal, equipe.
  Colonnes typees, tri, filtres, pagination et selection viennent de la bibliotheque, jamais
  d'une implementation maison. Le rendu utilise les primitives de table shadcn/ui.
- **Listes paginees : tout cote serveur** (decision du proprietaire du projet, 2026-10-07). Toute
  liste qui grandit (inscrits, preuves, releve, evenements, journaux, organisations et comptes de
  la console, vitrine) pagine, cherche, filtre et trie cote serveur : le navigateur ne recoit que
  la page affichee. `App\Support\ListPage` (25 lignes, 24 pour les cartes ; une page au-dela de la
  derniere ramene a la derniere ; `ofCollection` pour un filtre qui ne s'ecrit pas en SQL, comme
  les signaux des preuves ou l'etat d'une organisation), `useServerList` cote client (recherche,
  filtres, tri et page dans l'adresse ; changer un filtre ramene a la page 1) et `ListPagination`
  (Premier, Precedent, `1 … 49 [50] 51 … 100`, Suivant, Dernier). Exceptions voulues : les listes
  courtes par nature (unites, profils, comptes de versement, membres, operateurs, plans), sans
  pagination, et la recherche « sans scan » de l'entree, bornee a dix resultats et jamais paginee
  (decision du 2026-10-02 : elle ne doit pas permettre de parcourir la liste des invites).
- Formulaires : le `useForm` **natif d'Inertia** (`@inertiajs/react`), avec les memes regles
  cote serveur dans les Form Requests. Decision actee a l'etape 4 (formulaire d'inscription) :
  tous les formulaires du projet (tenants, profils, organisation, unites) etaient deja ecrits
  ainsi avant que ce document n'impose React Hook Form et Zod, jamais installes ni utilises nulle
  part. Rester sur `useForm` evite un ecart de style avec l'existant plutot que d'introduire une
  seconde facon d'ecrire un formulaire dans la meme base de code.
- **Validation en temps reel** (decision du proprietaire du projet, 2026-10-09) : a la sortie d'un champ, le serveur
  rejoue les regles de la Form Request sur lui seul (**Precognition** de Laravel, deja embarquee par Inertia, aucun
  paquet a ajouter) : route en `->middleware('precognitive')`, `validate(champ)` du `<Form>` d'Inertia, nom du champ
  converti par `validatedFieldName()`. Les regles restent a un seul endroit. Premier formulaire : evenement. **Jamais sur
  une route limitee ou a effet de bord** (inscription d'un invite, connexion) : chaque requete de validation compterait
  dans le limiteur. Le message d'un champ disparait des qu'on le retouche (`InputError`).
- Graphiques : **Recharts**. Dates : **date-fns** en locale francaise.
- QR : generation cote serveur (**bwip-js** ou equivalent), lecture camera avec
  **@zxing/browser**.

Avant d'ecrire un composant, verifier qu'il n'existe pas deja dans la bibliotheque installee
ou dans `resources/js/components/ui`. Un composant maison ne se justifie que pour un element
propre au metier : carte d'invitation, plan de salle, viseur de scan, compte a rebours de
reservation.

---

## Respecter les bonnes pratiques de chaque outil

Une brique s'ecrit **comme son ecosysteme attend qu'elle s'ecrive**, pas comme on l'aurait
ecrite ailleurs. Avant d'ajouter du code sur une technologie du projet, verifier la maniere
recommandee par sa documentation officielle, et la suivre. Une solution maison qui contourne
le mecanisme prevu par l'outil est une dette, meme quand elle fonctionne.

Concretement :

- **Laravel.** Les conventions du framework font foi : nommage des tables et des cles, Eloquent
  plutot que du SQL a la main, Form Requests, Policies, Actions, Events, Jobs, Enums adosses
  aux colonnes. Ne pas reimplementer ce que le framework fournit deja (validation, hachage,
  signature d'URL, limitation de debit, planification, files).
- **Inertia.** Les controleurs rendent des pages, pas du JSON. Les props partagees passent par
  le middleware dedie. Pas d'API REST parallele pour le back-office.
- **React.** Composants fonctionnels, hooks, un composant par fichier, etat local minimal,
  pas de logique metier dans le rendu. Suivre les regles des hooks, sans les contourner.
- **TypeScript.** Types explicites sur les contrats serveur vers client. Pas de `any`, pas de
  `as` pour faire taire le compilateur : corriger le type.
- **Paquets tiers.** Utiliser les points d'extension prevus, pas la modification de leur
  comportement interne. Si un paquet publie une configuration, la configurer plutot que de le
  detourner.
- **Tests.** Les assertions et les fabriques du framework, pas des verifications maison sur les
  memes faits.

Quand une bonne pratique de l'outil entre en conflit avec une regle de ce fichier ou de
`SECURITY.md`, ce sont ces documents qui l'emportent, et la raison doit etre ecrite en
commentaire a l'endroit du compromis.

---

## Navigation : ne pas laisser un ecran orphelin

Un ecran de back-office nouvellement construit devient accessible **dans le meme changement**
qui l'introduit : lien dans la barre laterale quand c'est un espace global (tableau de bord,
equipe, reglages), ou lien contextuel depuis la ressource dont il depend (une ligne de la liste
des evenements renvoie vers les preuves, le plan de salle, le scan de cet evenement precis). Un
controleur, une route et une page sans lien pour y arriver obligent le proprietaire du projet a
connaitre l'URL par coeur pour verifier le travail : ce n'est jamais termine tant que ce lien
n'existe pas, meme si la fonctionnalite elle-meme fonctionne. Corollaire : en reprenant une
etape, verifier d'abord qu'aucun ecran deja construit n'est reste orphelin (c'etait le cas des
preuves et du plan de salle avant l'etape 7), plutot que de n'y penser que pour le nouvel ecran.

---

## Conventions de code

- **Respecter le code existant.** Lire les conventions du projet avant d'ajouter du code et
  s'y conformer, plutot que d'introduire un nouveau style.
- Nommage semantique et explicite, en anglais dans le code, en francais dans les textes
  affiches : `SeatHold`, `ProofSubmission`, `RegistrationPurgeService`, `remainingSeats`, et
  jamais `data`, `tmp`, `handleClick2`.
- Laravel : controleurs minces, **Form Requests** pour la validation, **Policies** pour les
  autorisations, **Actions** ou **Services** pour la logique metier, **Events** et
  **Listeners** pour les effets de bord, **Jobs** pour l'asynchrone, **Enums** PHP pour les
  statuts. Aucune requete Eloquent dans une vue ou un composant React.
- React : un composant par fichier, pages dans `resources/js/pages`, composants partages dans
  `resources/js/components`, hooks dans `resources/js/hooks`. Pas de logique metier dans les
  composants.
- Types partages : maintenir des types TypeScript pour les props Inertia, afin que le contrat
  serveur vers client soit verifie a la compilation.
- **Commentaires seulement quand ils sont necessaires** : regle metier non evidente, choix de
  verrouillage, contrainte reglementaire. Pas de paraphrase du code, pas de banniere
  decorative.
- Aucun **emoji** et aucun **tiret cadratin** dans le code, les commentaires, les messages de
  commit ou les textes affiches. Utiliser la virgule, le deux-points ou la parenthese.
- Formatage automatique : **Pint** pour PHP, **Prettier** et **ESLint** pour TypeScript, en
  hook de pre-commit.
- Tests : **Pest** pour le back, **Vitest** plus **Testing Library** pour le front, tests de
  bout en bout sur les parcours critiques. Les tests du front vivent a cote du fichier qu'ils
  verifient (`search.ts`, `search.test.ts`), importent depuis `vite-plus/test` et se lancent par
  `npm test` (`vp test run`, environnement `jsdom`, reglage dans `vite.config.ts`). Un composant
  qui lit ses textes par `useTranslation()` se teste avec ce hook simule : la traduction rend la
  cle, le test porte sur ce que le composant affiche.
- Tests de bout en bout : **Playwright** (choix du proprietaire du projet, 2026-10-02, pour le scan
  hors connexion et Safari d'iPhone), dossier `e2e/`, `npm run test:e2e`. Ils tournent contre une
  application lancee a part, sur ses propres bases et fichiers sous `storage/e2e`
  (`e2e/environment.ts`, environnement `e2e`), remise a zero et semee a chaque execution : jamais
  contre les donnees de developpement. Les elements se designent par leur `data-test`.

---

## Methode : le test avant le code

**Ecrire le test en premier**, des que le comportement est verifiable : regle metier, calcul,
autorisation, validation, transition de statut, endpoint. Le cycle est test rouge, puis code
minimal qui le fait passer, puis remaniement.

- Un test par regle, nomme en francais et lisible comme une phrase :
  `it('refuse une preuve deposee apres expiration du decompte')`.
- **Toutes les regles de `README.md` section 2 doivent avoir un test avant leur
  implementation.** Aucune exception sur la disponibilite des places, la priorite, le decompte
  de reservation, les purges et l'isolation des locataires.
- Tests de concurrence obligatoires sur la reservation : deux requetes simultanees sur la
  derniere place, une seule aboutit.
- Tests d'autorisation obligatoires sur chaque route du back-office : chaque role est teste
  autorise et refuse, et un locataire tiers recoit 404.
- Une correction de bogue commence par un test qui reproduit le bogue.
- Pas de test pour du code trivial sans logique : accesseur simple, mapping direct, composant
  purement presentationnel.

---

## Ordre de travail : toute l'interface avant le reste du serveur

Decision du proprietaire du projet (2026-09-21) : avant de poursuivre le travail serveur qui
reste, **terminer tous les ecrans de `README.md` section 4**. But : avoir un apercu global du
chantier, juger l'ensemble du produit a l'ecran avant d'investir dans ce qu'il reste a
construire cote serveur.

- Un ecran dont le serveur n'existe pas encore se construit quand meme : page React, types des
  props, textes fr et en, lien de navigation, et les etats complets (vide, chargement, erreur,
  permission refusee). Rien ne reste sans lien pour y arriver (voir « Navigation »).
- Ses donnees viennent d'un **jeu d'exemple**, jamais de logique metier ecrite a la hate pour
  faire illusion. Le jeu d'exemple se voit : bandeau « donnees d'exemple » sur la page et
  `isSample: true` dans les props. Aucun chiffre d'exemple ne se presente comme reel.
- Le controleur provisoire ne porte que le rendu : route, autorisation, props d'exemple. Chaque
  point provisoire est marque d'un commentaire `PROVISOIRE`, et le controleur est **remplace**, pas
  complete, quand le serveur arrive.
- Les regles de ce document valent pour l'interface comme pour le reste : textes traduits dans les
  deux langues, accessibilite, un composant par fichier, aucune logique metier dans un composant.
- Le travail serveur reprend ensuite ecran par ecran, en remplacant les donnees d'exemple, test
  avant code.

---

## Limitation de debit

Utiliser les limiteurs Laravel (`RateLimiter`, middleware `throttle`) partout ou l'abus est
possible, avec des limiteurs nommes et non le seul reglage par defaut.

| Point d'entree              | Limite indicative       | Cle                         |
| --------------------------- | ----------------------- | --------------------------- |
| Connexion                   | 5 tentatives par minute | email plus adresse IP       |
| Verification 2FA            | 5 tentatives par minute | session utilisateur         |
| Lien public (toute page)    | 120 requetes par minute | adresse IP                  |
| Creation de reservation     | 10 acceptees par 10 min | adresse IP (100 par /24)    |
| Soumission de preuve        | 5 acceptees par heure   | inscription plus adresse IP |
| Lien de reprise (gestes)    | 10 par heure            | jeton plus adresse IP       |
| Lien de reprise (lecture)   | 60 par heure            | jeton plus adresse IP       |
| Scan a l'entree             | 60 par minute           | utilisateur agent           |
| Exports et import de releve | 30 par heure, reglable  | utilisateur                 |
| Jeu : rejoindre            | 10 par minute           | billet plus adresse IP      |
| Jeu : page et reprise      | 60 par minute           | telephone (cookie)          |
| Jeu : reponse              | 30 par minute           | telephone (cookie)          |
| Jeu : rejoindre l'essai    | 30 par minute           | code de l'essai plus IP     |

**Reglage du 2026-10-13** (les valeurs ci-dessus sont indicatives, ajustees apres que des limites trop
serrees aient bloque l'usage reel) :

- Un refus (validation, numero deja pris, capture refusee) ne compte pas dans les plafonds de creation de
  reservation et de depot de preuve (`Limit::after()`) ; un plafond plus large compte tout (60 essais par
  10 minutes pour la creation, 30 par heure pour les preuves).
- `public-link` est large (120) parce que les operateurs mobiles partagent peu d'adresses entre beaucoup
  d'abonnes et qu'un lien distribue sur un groupe WhatsApp amene des dizaines d'invites en quelques secondes.
- **Toute page qui interroge le serveur seule (sondage) a son propre limiteur** et est retiree de
  `public-link` : l'attente du message WhatsApp (`verification-poll`, 30 par minute, toutes les trois
  secondes). Avant d'ajouter un sondage ou un rechargement automatique, compter ses requetes contre chaque
  limiteur de sa route.
- La lecture de la page de reservation (`resume-view`, 60 par heure plus 600 par adresse tous jetons
  confondus) est separee des gestes qui agissent (`resume`, 10 par heure).

La limite d'exports se regle depuis l'ecran Securite de la console (`App\Settings\ProtectionSettings`,
decision du 2026-10-02) : trente au depart, jamais retirable, chaque reglage au journal central.

Verrouillage progressif apres echecs repetes sur la connexion et la 2FA. Chaque blocage est
journalise. Les reponses limitees renvoient un message utile, jamais un code technique brut.

---

## Base de donnees : ne rien changer sans demande explicite

- **Ne pas modifier la configuration de base de donnees existante** : connexion par defaut,
  hote, port, nom de base, identifiants, moteur, jeu de caracteres, `DB_*` du `.env`.
  Toute modification doit etre demandee explicitement par le proprietaire du projet.
- Si un besoin semble exiger un changement de configuration, le signaler et attendre l'accord
  au lieu de l'appliquer.
- Les migrations ajoutent des tables et des colonnes ; elles ne renomment ni ne suppriment une
  structure existante sans accord explicite.

### Bascule vers PostgreSQL (decision du 2026-10-13, en cours)

Le proprietaire du projet a decide que **la production tourne sur PostgreSQL**, installe sur le serveur
(hors des conteneurs), et a demande le chantier le 2026-10-14. Le moteur se choisit par
`DB_CENTRAL_DRIVER` (`sqlite` par defaut, `pgsql`) ; `DB_CONNECTION` reste `central`. Un fichier
`.env.pgsql` (ignore par git) porte les identifiants des essais locaux, chargeables dans l'environnement
du processus sans toucher a `.env`.

Fait et verifie sur PostgreSQL 18 : migrations centrales et d'organisation, creation d'une organisation
(la base se cree **avant** la transaction, `CREATE DATABASE` y etant interdit ; `TenantDatabaseConfig`
ignore les colonnes `tenancy_db_username` et `tenancy_db_password` vides), nommage et orphelins
(`pg_database`), effacement, extension `unaccent` (migration centrale et d'organisation), sauvegardes par
`pg_dump`. **Reste** : la suite de tests complete sur PostgreSQL, et la grille de `SECURITY.md` rejouee,
concurrence sur la derniere place comprise (`lockForUpdate()` y est enfin actif).

### Etat de SQLite (developpement et tests)

SQLite reste le moteur par defaut du developpement et de la suite de tests (base centrale en memoire).
Les deux moteurs doivent continuer de fonctionner : une modification qui ne marche que sur l'un est un bogue.

Deux consequences a compenser dans le code, pas a ignorer :

- **`lockForUpdate()` est sans effet en SQLite.** La grammaire SQLite de Laravel compile la
  clause de verrouillage en chaine vide : l'appel passe sans erreur et sans protection. La
  garantie contre la survente ne peut donc pas reposer dessus. Elle repose sur une
  **contrainte d'unicite reelle en base** pour l'attribution de siege, plus un verrou
  atomique applicatif (`Cache::lock()`) par evenement autour du calcul et de la creation
  d'une reservation. Continuer d'ecrire `lockForUpdate()` : inoperant aujourd'hui, actif le
  jour du basculement.
- **La Row Level Security n'est plus le sujet.** L'isolation entre locataires repose desormais
  sur une base separee par organisation via `stancl/tenancy`, pas sur une politique RLS
  Postgres : elle fonctionne donc a l'identique des aujourd'hui, en SQLite (un fichier
  `.sqlite` par locataire), et sans rien a changer le jour ou le projet passe sur PostgreSQL
  (une base par locataire, au lieu d'un fichier). Voir la section « Multi-locataire ».

Les tests de concurrence sur la derniere place restent obligatoires, mais SQLite etant
mono-ecrivain, ils verifient la contrainte d'integrite, pas une vraie course. Le nom du test
doit le dire, et la grille de `SECURITY.md` sera rejouee sur PostgreSQL avant production.

Les migrations restent **portables** : aucune syntaxe propre a PostgreSQL, la RLS arrivera
dans une migration separee et tardive.

---

## Donnees de demonstration : factories et seeders

Chaque modele metier a une **factory** avec des donnees credibles en francais, via Faker en
locale `fr_FR`, et des etats nommes pour les cas metier : `held()`, `proofSubmitted()`,
`confirmed()`, `expired()`, `purged()`, `waitlisted()`.

Seeders a fournir :

- `DatabaseSeeder` orchestre l'ensemble et reste idempotent.
- `UnitSeeder` : les unites du locataire, `ELIAKIM`, `QODESH`, `SENTINELLES`, `ELISHAMA`,
  `CHOSEN`, `ETAT MAJOR`, `Aucune`.
- `PlanSeeder` : Essentiel, Association, Institution avec leurs quotas.
- `TenantSeeder` : une organisation de demonstration complete, marque et identite legale.
- `EventSeeder` : plusieurs evenements couvrant les statuts en cours, ouvert, brouillon,
  termine, dont un evenement complet pour eprouver la liste d'attente.
- `RegistrationSeeder` : inscriptions reparties sur tous les statuts, avec accompagnateurs et
  unites, tables attribuees pour les inscriptions confirmees.
- `PaymentProofSeeder` : preuves saines et preuves douteuses, reference dupliquee, precision
  laissee par l'invite, capture deja vue.
- `TeamSeeder` : un membre par role, Proprietaire, Tresorier, Hotesse, Lecture.

### Compte principal de developpement

```
email    : admin@convive.com
mot de passe : password
role     : Proprietaire
```

Ce compte est cree par le seeder, uniquement hors production. La 2FA est desactivee pour lui
en environnement local afin de ne pas bloquer le developpement, et son mot de passe n'est
jamais un identifiant valide en production.

---

## Paquets : verifier avant d'installer, et demander avant d'ajouter

Avant d'ajouter une dependance qui n'est pas deja actee dans ce document, **comparer les
alternatives serieuses du moment** : etat de maintenance (derniere version, reactivite aux
versions Laravel recentes), adoption reelle, qualite de la documentation, adequation precise
au besoin.

**Ne pas installer directement.** Presenter au proprietaire du projet le choix envisage, les
alternatives ecartees et pourquoi, avant d'executer `composer require` ou `npm install`. La
decision finale lui revient. Cette regle ne s'applique pas aux paquets deja actes dans ce
document (la table Spatie, `stancl/tenancy`, etc.) : ce sont des choix deja tranches, a
utiliser sans les reproposer a chaque session. Un changement de version majeure ou
l'apparition d'une alternative clairement superieure a un choix deja fait se signale plutot
que de rester tu, mais n'autorise pas non plus un remplacement unilateral.

## Paquets : privilegier Spatie

Avant d'ecrire une brique transverse, verifier qu'un paquet Spatie la couvre. Ils sont le
choix par defaut, pour la coherence et la maintenance.

| Besoin                                                 | Paquet                                       |
| ------------------------------------------------------ | -------------------------------------------- |
| Roles et permissions                                   | `spatie/laravel-permission`                  |
| Journal d'audit                                        | `spatie/laravel-activitylog`                 |
| Fichiers deposes, conversions, URL signees             | `spatie/laravel-medialibrary`                |
| Rendu PDF (billets, recus, listes de controle)         | `spatie/laravel-pdf`                         |
| Reglages de la plateforme, de locataire et d'evenement | `spatie/laravel-settings`                    |
| Enums riches                                           | `spatie/laravel-data` et `spatie/enum`       |
| Objets de transfert vers Inertia                       | `spatie/laravel-data`                        |
| Sauvegardes                                            | `spatie/laravel-backup`                      |
| Surveillance de l'etat de l'application                | `spatie/laravel-health`                      |
| Requetes filtrables et triables                        | `spatie/laravel-query-builder`               |
| Etiquettes libres                                      | `spatie/laravel-tags`                        |
| Traduction de contenu                                  | `spatie/laravel-translatable`                |
| Webhooks entrants et sortants                          | `spatie/laravel-webhook-client` et `-server` |
| Sitemap et robots du site produit                      | `spatie/laravel-sitemap`                     |

Un paquet hors Spatie ne se justifie que si aucun equivalent Spatie n'existe : Inertia,
maatwebsite/excel, bwip-js, les bibliotheques front, et **le multi-locataire**, couvert par
`stancl/tenancy` (voir section suivante). Spatie ne propose pas de solution a base separee par
locataire ; `stancl/tenancy` est le paquet Laravel de reference sur ce terrain precis, avec un
support mature du mode multi-base et des connecteurs SQLite comme PostgreSQL.

## README : signaler une incoherence, ne jamais la corriger seul

`README.md` est la specification fonctionnelle de reference. Si une incoherence y apparait,
qu'elle vienne d'une contradiction interne, d'un choix devenu obsolete ou d'un ecart avec ce
que le code fait reellement, **ne pas la corriger de sa propre initiative**. Signaler le
passage concerne, expliquer en quoi il ne tient pas la route, proposer une solution et la
raison de ce choix precis plutot qu'une alternative, puis attendre la validation du proprietaire
du projet avant de modifier le document. Le README decrit des decisions produit, pas des
details d'implementation : une correction unilaterale, meme bien intentionnee, risque de trancher
a la place du proprietaire.

---

## Multi-locataire : isolation stricte

Le cloisonnement des donnees est la garantie centrale du produit. **Decision du proprietaire
du projet : une base de donnees physiquement separee par locataire, via `stancl/tenancy`.**
Ce n'est plus un filtrage applicatif a esperer sans faille, c'est une frontiere que le moteur
de base de donnees lui-meme ne peut pas franchir : une requete qui oublierait un filtre ne
peut pas lire les donnees d'un autre locataire, parce qu'elle n'est tout simplement pas
connectee a sa base.

### Ce qui vit ou

**Base centrale** (une seule, partagee) : tout ce qui doit etre lisible ou modifiable **a
travers** les locataires.

- `tenants` (etendu depuis le modele de `stancl/tenancy`) et `domains` : le registre des
  organisations et leurs sous-domaines.
- `users`, `tenant_members`, `tenant_invitations` : un utilisateur appartient a plusieurs
  organisations, doit pouvoir lister les siennes et en changer sans re-authentification, ce
  qui exige une vue centrale.
- `tenant_brandings` (identite legale et marque) : lu par le lien public avant meme que la
  tenancy ne soit initialisee (logo, couleurs, nom affiche), et par le registre lui-meme au
  meme titre que `domains`. Reste central plutot que de forcer une bascule de connexion pour
  un simple affichage.
- Le journal d'audit **des actions centrales** (creation d'organisation, changement de plan,
  facturation).

**Base de chaque locataire** (une par organisation, creee et migree a l'ouverture de l'espace) :
tout le reste, ce qui n'a de sens qu'a l'interieur d'une organisation.

- `events`, `payment_accounts`, `units` et toutes les tables qui suivront (inscriptions,
  preuves, tables, billets, scans, messages).
- `profiles`, `model_has_profiles`, `profile_has_permissions` : `spatie/laravel-permission`
  **sans mode `teams`**. Chaque locataire ayant sa propre base, la colonne d'equipe qui servait
  a cloisonner plusieurs organisations dans une table partagee n'a plus de raison d'etre : la
  base est deja la frontiere. Un profil « Tresorier » de l'organisation A et un profil du meme
  nom dans l'organisation B ne partagent litteralement aucune ligne, dans aucune table.
- Le journal d'audit **des actions du locataire**.

Consequence directe : plus aucune de ces tables ne porte de colonne `tenant_id`. Ce n'est pas
une omission a corriger, c'est le but de l'exercice.

### Ce que fait `stancl/tenancy`

1. **Identification.** Le sous-domaine pour le lien public de l'evenement
   (`InitializeTenancyBySubdomain`), le segment `{tenant}` de l'URL pour le back-office
   authentifie (resolveur par chemin, en gardant l'ergonomie deja construite : un utilisateur
   reste sur le domaine principal et change d'espace sans changer d'adresse). Les deux
   strategies coexistent, `stancl/tenancy` le permet nativement.
2. **Bascule de connexion.** Des l'identification faite, `tenancy()->initialize($tenant)`
   change la connexion de base de donnees par defaut pour celle du locataire. Tout modele
   Eloquent sans mention explicite de connexion lit et ecrit alors dans la bonne base, sans
   scope global, sans `tenant_id` a poser a la creation.
3. **Verification a l'autorisation.** Une Policy n'a plus a comparer un `tenant_id` : une
   ressource resolue est necessairement celle du locataire courant, puisqu'aucune autre n'est
   accessible depuis cette connexion. Elle verifie seulement le role et la permission. Un objet
   qui n'existe pas dans la base courante renvoie **404**, jamais 403, comme avant.
4. **Bootstrappers.** Cache, sessions, files et stockage sont prefixes ou isoles par
   `stancl/tenancy` lui-meme (bootstrappers officiels), plutot que par un prefixage maison :
   moins de code, moins de points d'oubli.

### Ce qui reste a surveiller malgre la base separee

La separation physique retire la classe de bogue la plus grave (oubli de scope, injection SQL
qui remonterait une autre organisation), mais deplace le risque plutot que de l'annuler :

- **Tenancy non initialisee.** Un job, une commande Artisan ou une tache planifiee qui
  s'execute sans avoir appele `tenancy()->initialize()` lit la base centrale ou aucune base
  tenant : refus d'executer la logique metier plutot qu'une execution silencieuse sur la
  mauvaise base. Une tache qui doit balayer tous les locataires boucle sur eux et initialise
  la tenancy a chaque tour (`tenancy()->runForMultiple()` ou equivalent), jamais une requete
  large sur une base qui n'existerait pas de toute facon.
- **Fuite entre domaine central et domaine locataire.** Une route du back-office central
  (facturation, creation d'organisation) ne doit pas rester accessible une fois la tenancy
  initialisee, et inversement : `stancl/tenancy` fournit `PreventAccessFromCentralDomains` et
  son inverse, a appliquer sur les deux groupes de routes.
- **Base de donnees non migree pour un nouveau locataire.** La creation d'une organisation
  cree le fichier ou la base, puis y rejoue les migrations `database/migrations/tenant/`
  **dans la meme operation** : un locataire sans ses migrations est un locataire casse, pas un
  cas a rattraper plus tard.
- **Tests d'isolation toujours obligatoires**, mais leur nature change : il ne s'agit plus de
  verifier qu'un filtre a bien ete applique, mais qu'aucune route ne repond avec les donnees
  d'un autre locataire meme quand on force l'acces (parce que la base n'est litteralement pas
  celle qui est interrogee).

### Ce qui reste central malgre tout, et donc encore filtre a la main

Les tables centrales (`tenant_members`, `tenant_invitations`, `tenant_brandings`, `domains`)
ne beneficient pas de la separation physique, puisqu'elles servent precisement a raisonner **a
travers** les locataires. Elles gardent une colonne `tenant_id`, un scope explicite dans les
requetes qui les touchent, et les memes regles qu'avant : Policy qui verifie l'appartenance,
404 sur acces croise, test d'isolation par route.

### Etat de la migration

**Migration terminee.** `App\Models\Tenant` implemente `TenantWithDatabase` : chaque
organisation a sa propre base (un fichier SQLite aujourd'hui, voir « Nom du fichier de base » plus
bas). Le mecanisme provisoire ecrit
avant cette decision (`App\Concerns\BelongsToTenant`, `App\Support\TenantContext`,
`App\Http\Middleware\ResolveCurrentTenant`, scope global et `tenant_id` sur les tables metier) a
ete retire du code. Les mentions qui en subsistent ailleurs dans ce document decrivent cet ancien
etat et ne font plus foi : c'est cette section qui l'emporte.

Ce qui est en place :

- **Back-office** : `App\Http\Middleware\EnsureTenantMembership` resout l'organisation par le
  segment `{tenant}` de l'URL, verifie l'appartenance (404 sinon), puis initialise la tenancy.
  Elle passe avant `SubstituteBindings` (`bootstrap/app.php`), pour que `{event}`, `{unit}`,
  `{profile}`... se resolvent deja dans la base du locataire. Pas de `scopeBindings()` sur ces
  sous-modeles : ils vivent dans une autre base physique.
- **Liens publics** : `InitializeTenancyBySubdomain` et `PreventAccessFromCentralDomains`
  (`routes/public.php`), plus `App\Http\Middleware\EndTenancy` pour revenir a la base centrale en
  fin de requete.
- **Taches planifiees et commandes** : elles bouclent sur les organisations et posent le contexte
  a chaque tour (`$tenant->run()` ou son alias `asCurrent()`).
- **Nouvelle table metier** : directement dans `database/migrations/tenant/`, sans colonne
  `tenant_id`. **Deploiement** : `php artisan migrate`, `php artisan tenants:migrate`,
  `php artisan tenants:sync-permissions`, sans quoi une organisation deja ouverte garde un schema
  ou un catalogue de permissions en retard ; puis `php artisan convive:release`, qui estampille
  la livraison (date et identifiant de la modification, affiches a cote du numero de version que
  le proprietaire du projet choisit dans `APP_VERSION`).

### Nom du fichier de base, orphelins

Incident du 2026-10-04 : une creation d'organisation echouee avait laisse `tenant16.sqlite` sans
organisation ; SQLite reprenant le numero 16, toute creation de compte echouait ensuite.

- **Nom tire au hasard** (decision du proprietaire du projet) : `tenant_<ULID>.sqlite`, genere par
  `App\Support\TenantDatabaseName` via le point d'extension du paquet
  (`DatabaseConfig::generateDatabaseNamesUsing`), garde pour toujours dans `tenants.tenancy_db_name`
  (index unique). Un nom deja pris (fichier present ou nom enregistre) est tire de nouveau. Les
  organisations ouvertes avant gardent `tenant<numero>.sqlite`. Ne jamais recalculer un nom a partir
  du numero.
- **Creation echouee** : `CreateTenant` efface la base creee par la tentative (jamais un fichier
  trouve en place) ; la personne lit un message clair et l'equipe est prevenue a
  `CONVIVE_ALERT_EMAIL` (`TenantCreationFailure`).
- **Orphelin** : `TenantDatabaseFiles::orphans()`, controle `orphan_databases` de la sante
  technique (alerte par courriel), bouton « Supprimer » reserve a la zone `health` de la console,
  journalise. Une organisation en corbeille n'est jamais un orphelin.
- **Sauvegardes** : chaque base est copiee sous son nom reel.

### Nommage du locataire

Le locataire est le modele `Tenant`. Le starter Laravel livrait cette notion sous le nom
`Team` ; elle a ete renommee en `Tenant`. Les tables centrales `tenants`, `domains`,
`tenant_members` et `tenant_invitations` portent une colonne `tenant_id` ou equivalente,
puisqu'elles vivent dans la base partagee et raisonnent a travers les locataires. Les tables
qui vivent dans la base d'un locataire (`events`, `payment_accounts`, `units`, `profiles`, et
ce qui suivra) n'en portent pas : la base elle-meme est le `tenant_id`. Il ne doit plus rester
de `Team` ni de `team_id` dans le code.

Dans les textes affiches, le locataire s'appelle **organisation**. Le mot « tenant » est du
jargon technique : il n'apparait jamais a l'ecran, dans un email ou dans un message d'erreur.

Les permissions du domaine « Equipe et profils » s'appellent `team.view`, `team.invite` et
`team.remove` : ici, `team` designe l'**equipe** d'une organisation, ses membres. Ce n'est pas
un reste de l'ancien modele `Team`.

---

## Profils et permissions

Les roles ne sont pas figes dans le code. L'exploitant compose ses propres **profils** a partir
d'un catalogue de permissions, lui fige.

### Ce qui est donnee et ce qui est code

- Les **permissions** sont un catalogue ferme declare dans `App\Enums\TenantPermission`, groupe
  par `App\Enums\TenantPermissionDomain`. Chaque entree correspond a un point de controle reel.
  On en ajoute quand un ecran l'exige ; on n'en retire jamais sans migration. **Aucune
  permission n'est creee depuis l'interface** : le controle d'acces deviendrait falsifiable par
  saisie.
- Les **profils** sont des donnees propres a chaque locataire : le modele `App\Models\Profile`,
  qui etend le role de `spatie/laravel-permission` **sans mode `teams`** (voir « Configuration
  Spatie » plus bas) : ils vivent dans la base du locataire. Deux organisations peuvent avoir un
  profil du meme nom sans se toucher.

### Configuration Spatie

Le paquet est reconfigure pour parler le vocabulaire du produit : table `profiles`, pivots
`model_has_profiles` et `profile_has_permissions`, cle de pivot `profile_id`, modele de role
`App\Models\Profile`. **Sans mode `teams`** : chaque locataire ayant sa propre base de donnees
(voir « Multi-locataire »), la colonne d'equipe qui aurait servi a cloisonner plusieurs
organisations dans une table partagee n'a plus de role a jouer, la base est deja la frontiere.
`tenant_members`, dans la base centrale, ne porte que l'appartenance et le renvoi vers la base
du locataire ; le profil, lui, vit dans l'affectation Spatie **a l'interieur** de cette base,
pour qu'il n'y ait qu'une seule source de verite localement.

### Regles a ne pas contourner

- Quatre profils sont crees a l'ouverture d'un espace : **Proprietaire**, systeme, qui detient
  tout le catalogue et n'est ni modifiable ni supprimable ; puis les **profils de base**
  Tresorier, Hotesse et Lecture (`App\Enums\StarterProfile`, colonne `profiles.starter`).
- **Les profils de base sont figes** (decision du proprietaire du projet, 2026-10-07) : ni
  modifiables ni supprimables (`Profile::isLocked()`, `ProfilePolicy`), pour qu'un meme nom veuille
  dire la meme chose dans toutes les organisations. `tenants:sync-permissions` leur rend leurs
  reglages d'origine et les recree s'ils manquent. L'organisation peut les **masquer**
  (`hidden_at`) : un profil masque n'est propose dans aucun formulaire (`Profile::scopeAssignable()`,
  regles `exists` des Form Requests), ceux qui le portent le gardent avec ses droits. Pour une
  variante, elle duplique le profil ou cree le sien.
- Un locataire conserve toujours au moins un Proprietaire actif : le dernier ne peut pas perdre
  son profil.
- `profiles.manage` ne permet pas d'accorder une permission que l'acteur ne detient pas
  lui-meme, ni d'affecter un profil qui en detient plus que le sien. Sans cette double regle, la
  gestion des profils est un chemin d'elevation de privileges.
- Un membre ne modifie pas le profil qu'il porte, et ne s'affecte pas un autre profil.
- Un profil porte par des membres ne se supprime pas : il faut d'abord les reaffecter, et la
  confirmation indique combien ils sont.
- Une modification de profil prend effet immediatement : le cache de permissions est invalide.
- Toute creation, modification, suppression et affectation est **journalisee** avec l'acteur,
  l'avant et l'apres, via `spatie/laravel-activitylog`.

### Invitations d'equipe : le parcours de la personne invitee

Decisions du proprietaire du projet (2026-10-07) :

- **Le lien du courriel** mene a l'inscription quand aucun compte n'existe a l'adresse invitee, a
  la connexion sinon (`App\Notifications\Tenants\TenantInvitation`). Les deux pages se renvoient
  l'une a l'autre (« J'ai deja un compte »).
- **L'invitation suit tout le parcours** : son code est garde en session
  (`App\Support\PendingTenantInvitation`) jusqu'a ce que la personne accepte, refuse ou l'ecarte.
- **Inscription par invitation** : l'adresse est celle de l'invitation (refusee sinon), elle vaut
  verification, et **aucune organisation personnelle n'est ouverte** (`CreateNewUser`). La personne
  en ouvrira une plus tard depuis Reglages > Organisations si elle le souhaite.
- **Acceptation explicite**, depuis l'accueil des invitations (`invitations.index`, page
  `invitations`, habillage `AuthLayout` : elle sert aussi a un compte sans organisation). La
  connexion, l'inscription et le logo y menent tant qu'une invitation suivie n'est pas tranchee, ou
  quand le compte n'a aucune organisation. Jamais une erreur 403 a la place.
- **Adresse differente** : l'invitation n'est jamais rattachee ; l'accueil l'explique et propose
  de se connecter avec l'adresse invitee, ou de demander a l'organisateur de la renvoyer a
  l'adresse du compte.
- **Acceptation** : tous les Proprietaires en sont prevenus (`NotificationType::TeamInvitationAccepted`,
  dans l'application et par courriel par defaut, `NotificationType::defaultChannel()`), avec un lien
  vers la liste des membres.

### Double authentification exigee par le profil

Un profil porte le drapeau `requires_two_factor`. Ses porteurs n'atteignent pas le back-office
de l'organisation tant qu'ils n'ont pas active la 2FA : `EnsureTwoFactorForProfile` les renvoie
vers l'ecran de securite avec un message qui dit pourquoi.

- **Proprietaire et Tresorier l'exigent des l'ouverture d'un espace.** Ce sont les deux profils
  qui touchent a l'argent : comptes de versement, validation de preuves, facturation.
- Le profil systeme l'exige **toujours**, drapeau ou pas : `Profile::demandsTwoFactor()` le force.
  Sans cela, un Proprietaire pourrait desactiver l'exigence sur lui-meme.
- Le controle vient **apres** `EnsureTenantMembership` : un locataire tiers a deja recu 404, il
  n'apprend rien de l'existence de l'organisation.
- **Changer d'organisation et quitter une organisation restent hors de sa portee.** Un membre
  bloque ne doit pas se retrouver enferme : ces deux routes sont volontairement placees avant le
  middleware dans `routes/settings.php`.
- `config('convive.two_factor.enforced')` desactive le controle **en local uniquement**, pour ne
  pas bloquer le compte de developpement decrit plus haut, dont la 2FA est volontairement
  absente. En test et en production il est actif : les tests du back-office agissent donc avec
  `User::factory()->withTwoFactor()`.

### Codes de secours de la double authentification

SECURITY.md M5 : haches, a usage unique, denombres (fait le 2026-10-02).

- **Seule l'empreinte SHA-256 est gardee** (`App\Support\Auth\RecoveryCodes`), rangee dans la
  colonne chiffree de Fortify. `App\Listeners\SealRecoveryCodes` la pose des que Fortify cree des
  codes (activation, regeneration).
- **Affiches une seule fois**, sur l'ecran de securite, une fois la double authentification en
  service (`freshRecoveryCodes`, lu puis retire de la session). Ensuite l'ecran dit combien il en
  reste et propose d'en generer de nouveaux, apres confirmation.
- **Un code utilise est retire**, pas remplace : `User::replaceRecoveryCode()` remplace celui de
  Fortify, qui en creerait un nouveau que personne ne verrait.
- **La comparaison de Fortify est remplacee** (`App\Http\Requests\Auth\TwoFactorLoginRequest`, lie
  dans `FortifyServiceProvider`) : la sienne accepterait l'empreinte elle-meme comme code. Fortify
  n'offre pas de point d'extension pour cela ; a reverifier a chaque montee de version du paquet.

### Verifier une permission

Cote serveur : `$user->hasTenantPermission($tenant, TenantPermission::ProofsApprove)`. Les
affectations etant portees par le locataire, toute lecture passe par `withinTenant()`, qui
positionne puis restaure le contexte d'equipe du registrar. Une verification hors contexte de
locataire ne doit jamais repondre.

L'autorisation se declare dans les Policies et se joue **avant** la validation : elle vit dans
`authorize()` du Form Request, pas seulement dans le controleur. Sinon un membre non autorise
recoit un message d'erreur de validation qui le renseigne sur ce que le formulaire attend.

Cote client, le front recoit la liste des permissions effectives et `resources/js/lib/permissions.ts`
fournit `can()`. **Cela sert uniquement a masquer ce qui est interdit** : chaque route et chaque
action revalident cote serveur.

---

## Organisation : identite legale, marque et sous-domaine

Le formulaire d'organisation (`README.md` ecran 14) vit dans `tenant_brandings`, une table a
part : ces champs sont optionnels, volumineux, et lus seulement sur ce formulaire, les billets
et les recus. `tenants` reste ce qui est charge a chaque requete.

- **Trois permissions, trois formulaires.** `tenant.legal` pour l'identite legale,
  `tenant.branding` pour les couleurs, `tenant.domain` pour le sous-domaine. Ce ne sont pas
  trois noms pour la meme chose : un tresorier peut avoir a corriger un numero de contribuable
  sans toucher a la marque. Chaque formulaire porte son `authorize()`.
- **Rien n'est obligatoire a la saisie.** L'identite legale se remplit par morceaux.
  `Tenant::isReadyToPublish()` dit si elle suffit, et c'est cette methode qui gardera la
  publication d'un lien public a l'etape 3, pas la validation du formulaire.
  Exiges pour publier (`TenantBranding::RequiredToPublish`) : nom affiche, raison sociale, forme
  juridique, signataire, ville, pays, telephone, plus le sous-domaine. Le RCCM, le numero de
  contribuable et l'adresse du siege ne le sont pas pour l'instant (decision du 2026-10-07).
- **`is_personal` est un espace d'essai.** On ne demande ni papiers ni sous-domaine a
  l'inscription : on les demande le jour ou l'organisation publie. Un espace personnel reste
  donc utilisable, simplement pas publiable.
- **Formats permissifs, volontairement.** Le RCCM et le numero de contribuable varient d'un
  pays a l'autre de l'espace OHADA. Les regles refusent les caracteres impossibles, pas les
  formats inconnus : un motif trop strict rejetterait des identifiants valides.
- **Formes juridiques : catalogue ferme** (`App\Enums\LegalForm`), comme les permissions. La
  forme juridique figure sur les recus, elle ne se saisit pas en texte libre.
- **Sous-domaine.** Etiquette DNS en minuscules, normalisee avant validation pour que
  l'unicite et la valeur stockee parlent de la meme forme. `App\Support\Subdomain::Reserved`
  garde les adresses que les utilisateurs associent au produit lui-meme. Il devra etre **fige
  des qu'un lien public a ete distribue** : cette regle arrive a l'etape 3, avec les
  evenements.
- **Les trois enregistrements sont journalises** avec l'avant et l'apres. L'identite legale
  est, avec le compte de versement, l'endroit ou une modification discrete detourne l'argent.
- Les couleurs de marque sont stockees en hexadecimal : c'est ce que produit un
  `input[type=color]` et ce que consomment les emails, ou les fonctions de couleur modernes ne
  sont pas fiables. Defauts bordeaux `#7b1e3a` et or `#c9a227`.

### Fichiers de marque

Logo, bandeau, cachet et signature passent par `spatie/laravel-medialibrary`, sur le disque
`tenant_media` declare dans `config/filesystems.php`.

- **Hors racine web.** Racine `storage/app/tenant-media`, jamais `public/`. Le disque est
  declare `serve => true` : Laravel enregistre une route signee et `temporaryUrl()` devient
  disponible sur un disque local. `TenantBranding::brandFileUrl()` rend une URL **signee et
  expirante** (30 minutes par defaut). Aucune autre facon d'atteindre ces fichiers.
- **Ranges par locataire** : `tenants/{tenant_id}/{collection}/{media_id}/`, via
  `App\Support\TenantMediaPathGenerator`. Le chemin par defaut du paquet ne porte que
  l'identifiant du media ; ranger par locataire rend le cloisonnement visible sur le disque.
- **Reencodage systematique avant stockage**, avec `spatie/image`. Ce n'est pas une
  optimisation : une photo de cachet porte souvent la position GPS et le modele d'appareil de
  qui l'a prise. Le fichier stocke est une image et rien d'autre.
- **Le SVG est refuse.** Il peut porter du script, et rien ne le justifie pour un logo. Types
  acceptes : JPEG, PNG, WebP. 5 Mo au maximum.
- **La validation inspecte le contenu**, pas le nom : `image` plus `dimensions`, qui force un
  `getimagesize()`. Un script renomme en `.png` est refuse a la validation, avant que le
  reencodage n'echoue.
- Le nom de collection arrive par l'URL : il vient de `App\Enums\BrandFile`, jamais d'une
  chaine libre, sinon on ecrit dans une collection arbitraire.
- Depot et retrait sont journalises.

Le jour du basculement vers S3, seule l'entree `tenant_media` de `config/filesystems.php`
change.

---

## Evenements

- **La capacite est derivee**, jamais saisie : la somme des places des tables du plan de salle
  (`seating_tables.capacity`). Une capacite stockee a part finirait par diverger du plan de salle,
  et c'est le plan de salle qui fait foi le jour J.
- **Les tables n'ont pas toutes le meme nombre de places** (decision du 2026-09-29). Le formulaire
  decrit la salle en groupes (« 3 tables de 12, 20 tables de 8 ») ; `SyncSeatingTables` cree les
  tables des l'enregistrement, numerotees groupe apres groupe, et le plan de salle ajuste une
  table precise. Jamais une table sous le nombre de personnes deja placees, jamais une table
  occupee supprimee, jamais une capacite totale sous les places deja prises d'un evenement publie.
- **`table_count` et `seats_per_table` n'existent plus** (retires le 2026-10-02, avec l'accord du
  proprietaire du projet). La capacite est la somme des places des tables, un evenement sans table
  n'a aucune place. En test, la fabrique d'evenement pose vingt tables de dix places ; la cle
  `tables` de `create()` decrit une autre salle (`[nombre, places]`) ou aucune (`null`, quand le
  test pose ses propres tables).
- **Evenement sans table** (`events.seats_at_tables`, decision du 2026-10-08) : un rassemblement en
  plein air n'a ni plan de salle ni table. Le formulaire demande alors un nombre de places
  (`free_seats`) a la place des groupes ; la capacite reste derivee du plan de salle, qui ne porte
  qu'une table interne de ce nombre. Aucune table n'est attribuee (`AssignTable`), le plan de salle
  repond 404, le billet ne parle pas de table et affiche le nom du tarif de chaque personne. On ne
  quitte pas les tables tant qu'un invite y est assis. Un evenement qui n'a ni tables ni nombre de
  places n'a aucune place.
- **« Complet » n'est pas un statut stocke** mais un etat calcule. Un statut stocke devrait
  etre mis a jour par quelqu'un, et ce quelqu'un se tromperait au pire moment. Les statuts
  reellement stockes sont brouillon, ouvert, en cours, termine.
- **Publier est un acte separe de la modification.** `Event::isReadyToPublish()` en est le
  gardien : identite legale de l'organisation complete, sous-domaine, capacite non nulle, date
  **a venir**, **lieu** (decision du 2026-10-07), et **au moins un compte de versement visible
  rattache a l'evenement**. Un evenement qui n'offre aucun compte ne dit pas a l'invite ou verser ;
  un recu emis sans raison sociale n'a aucune valeur. `Event::missingBeforePublishing()` nomme ce qui
  manque : la fiche l'affiche, le refus du serveur aussi.
- **Le tarif est toujours renseigne** : 0 veut dire gratuit, un champ vide est refuse.
- **Categories de tarifs** (`event_price_categories`, decision du 2026-10-07) : l'exploitant saisit
  ses propres categories (nom, prix, quota obligatoire depuis le 2026-10-08), au moins une par evenement. Chaque personne,
  l'invite et chaque accompagnateur, choisit la sienne ; le montant du est la somme des prix choisis.
  Le quota est dans la capacite de la salle et se controle sous le verrou de reservation
  (`HoldRegistration`). Aucun lien avec les tables. `events.price_per_person` n'est plus que le tarif
  le plus bas (« a partir de »). Un evenement dont toutes les categories sont a 0 est gratuit
  (`Event::isFree()`) et n'exige aucun compte de versement. Une categorie deja choisie par quelqu'un
  ne se supprime pas.
- **Ce qui se fige et ce qui bouge apres publication** (decision du 2026-10-08, rigueur sur les
  evenements et les preuves) : le **nom et le prix d'un tarif deja choisi** ne changent plus
  (`EventPriceCategory::isChosen()`, seul le quota bouge) ; le **mode avec ou sans tables** ne change
  plus des qu'une inscription occupe une place ; un tarif choisi ne se retire pas. **Ajouter des
  places invite la liste d'attente** comme une annulation (`InviteWaitlistAfterGrowth`), et la
  capacite ne descend jamais sous les places prises. La date, le lieu et les echeances restent
  modifiables et journalises, **sans prevenir les inscrits** : la fiche le dit. Un message aux
  inscrits (geste « Reporter ») n'existe pas encore : WhatsApp exige un modele approuve par Meta.
- **Fin facultative** (`events.ends_at`, decision du 2026-10-09) : sans fin, le billet vaut 24 heures apres le
  debut (`Event::ticketValidUntil()`) ; avec une fin, jusqu'a cette fin. Un evenement est termine a sa fin, ou
  a son debut quand elle manque (`Event::hasEnded()`). **Un evenement publie ou deja reserve ne se termine pas
  dans le passe** (`SaveEventRequest`), on le cloture ; la file de preuves signale un evenement termine.
- **Fenetre d'entree d'un billet** (decision du 2026-10-09, reglages de l'evenement, formulaire) : marge apres
  la fin `entry_grace_minutes` (30 par defaut, 0 a 720), appliquee a `ticketValidUntil()` ; ouverture des portes
  `entry_opens_minutes_before` (vide : sans limite, 0 a 1 440), `ticketValidFrom()`. Le serveur (`ScanTicket`) et le
  scan hors connexion (`verifyTicketOffline`, statut `too_early`) la lisent de l'evenement, jamais du jeton : le
  format du QR ne change pas. Comme l'echeance, la plus tardive des deux fait foi pour la fin ; l'entree sans scan
  (`scan.manual`) n'est pas bornee par la fenetre, l'agent en repond.
- **Une preuve ne se depose plus sur un evenement cloture** (`SubmitPaymentProof`), meme pendant un
  decompte qui court encore : l'invite lit un message qui le dit.
- **Duree de reservation bornee** (decision du 2026-10-07) : curseur entre un minimum et un maximum
  regles depuis l'ecran Securite de la console (`App\Settings\ReservationSettings`, 5 et 60 minutes
  au depart, jamais hors de 1 a 1 440), revalides par `SaveEventRequest`.
- **Evenement gratuit** (tarif 0, `Event::isFree()`, decision du 2026-10-07) : l'inscription est
  confirmee a la reservation, sous le meme verrou que les places (`HoldRegistration`), sans decompte
  ni preuve ; table, billet et carte suivent comme apres une preuve validee
  (`FinalizeConfirmedRegistration`). Aucun compte de versement n'est exige pour publier.
- **Localisation sur une carte, facultative** (`events.venue_map_url`) : un lien vers un service de
  cartes connu (`App\Support\MapLink` : Google Maps, Apple Plans, OpenStreetMap, Waze, en https), ou
  des coordonnees converties en lien. Bouton « Voir l'itineraire » sur la page publique et le
  billet. Aucune carte chargee dans nos pages.
- **Le jeton du lien public** fait 32 octets d'aleatoire et **ne tourne jamais** : il est
  l'adresse de l'evenement pour tous ceux qui l'ont recue. Aucun identifiant sequentiel
  devinable dans une URL publique.
- **Publier fige le sous-domaine** de l'organisation : le changer casserait des adresses deja
  entre les mains des invites.
- **Un evenement publie ne se supprime pas**, il se cloture. Seul un brouillon se supprime.
- **La duplication ne reprend ni le jeton ni la date de publication** : c'est un autre
  evenement, il a sa propre adresse.
- Montants en **francs CFA sans decimale** : un entier est la representation exacte, pas une
  approximation.

Le back-office des evenements vit sous `{tenant}/events`, pas sous `settings` : un evenement
est le produit, pas un reglage.

### Lien public de l'evenement (README ecran 3)

Premiere surface non authentifiee du produit : visuel, date, heure, capacite, tarif, places
restantes, date limite, en lecture seule. Le formulaire d'inscription (ecran 4) et le paiement
(ecran 5) restent a construire ; le bouton « S'inscrire » n'est pour l'instant qu'un etat, pas
un lien.

- **Sous-domaine, pas chemin.** `Route::domain('{tenant_subdomain}.'.config('convive.public_domain'))`
  tient le role du `TenantFinder` decrit dans la section « Multi-locataire » : c'est
  `InitializeTenancyBySubdomain` (`routes/public.php`) qui lit `tenant_subdomain` et initialise la
  tenancy, donc la base du locataire. Un sous-domaine inconnu ne resout aucun locataire : 404.
- **L'acces croise est impossible par construction, pas verifie a la main.** Le jeton d'un
  evenement n'est cherche qu'a l'interieur du locataire deja resolu par le sous-domaine : le
  jeton d'une organisation A presente sous le sous-domaine de B ne trouve rien. Teste
  explicitement (`tests/Feature/Public/EventTest.php`).
- **Jeton inconnu et evenement jamais publie recoivent la meme reponse 404** qu'un sous-domaine
  inconnu : rien ne doit permettre de deviner ce qui existe.
- **`config('convive.public_domain')` ne porte jamais le port.** `Route::domain()` compare au
  host du header `Host`, que Symfony fournit toujours sans port : y inclure `:8000` empeche
  toute correspondance. Le port vient separement de `app.url` au moment de composer une URL
  complete (`Event::publicUrl()`).
- **Piege verifie en le corrigeant une fois : les arguments de controleur sur une route a
  domaine se lient par position, pas par nom, des que la methode declare moins de parametres
  que domaine plus chemin.** Avec `{tenant_subdomain}` en tete du domaine et `{token}` sur le
  chemin, une methode `show(string $token)` recevait la valeur du sous-domaine, pas celle du
  jeton, silencieusement (aucune erreur, un simple 404 en aval). Le controleur lit desormais
  `$request->route('token')` explicitement plutot que de compter sur l'injection implicite.
  A refaire a l'identique pour toute future route sur ce groupe de domaine.
- **Limite de debit `public-link`** (20 requetes par minute par adresse IP, table de
  `CLAUDE.md`), enregistree dans `AppServiceProvider`, testee jusqu'au 429.
- **Couleurs de marque du locataire appliquees**, jamais celles du back-office : elles arrivent
  deja validees par expression reguliere hexadecimale stricte, elles entrent donc sans risque
  dans une variable CSS (`--brand-primary`, `--brand-secondary`).
- **Dates formatees avec `date-fns`**, dans la langue de l'interface et non celle de l'appareil
  du visiteur : premiere utilisation du paquet prescrit par la pile technique, jusque-la absent
  du projet. Les ecrans plus anciens qui affichent encore une date via `toLocaleString()` du
  navigateur (`events/index.tsx`, `events/form.tsx`, `payment-accounts.tsx`) n'ont pas ete
  repris : a corriger a l'occasion, pas en urgence.

**Non couvert ici**, et a construire ailleurs : les en-tetes de securite (CSP a nonces, HSTS,
`X-Frame-Options`, `Referrer-Policy`, voir SECURITY.md H7) sont un chantier applicatif entier,
pas une chose a ajouter au cas par cas sur une seule route.

### Annonce sur le site produit

Decision du proprietaire du projet (2026-09-22) : au-dela du lien direct que l'organisateur
distribue lui-meme, un evenement peut aussi apparaitre dans une vitrine publique sur le site
produit (README ecran 1, domaine central, aucun sous-domaine), pour toucher un public qui n'a
jamais recu le lien. **Decision en service** (`announced_at`, table centrale `ShowcaseEvent`).

- **Opt-in, jamais automatique.** Publier un evenement ne l'annonce pas de lui-meme sur le site
  produit : c'est un second geste, volontaire, depuis le back-office de l'evenement (le meme
  ecran que la publication, ou un reglage a cote). Un evenement destine a un cercle ferme
  (inscription sur invitation directe uniquement) reste publiable sans jamais apparaitre dans
  la vitrine.
- **`announced_at`, pas un booleen.** Meme raison que `published_at` : savoir depuis quand
  l'evenement est annonce importe (tri par recence de la vitrine), et retirer l'annonce se lit
  comme le vider, pas comme le renverser. Colonne sur `events`, base du locataire.
- **Retirer l'annonce est toujours possible**, y compris apres publication : l'organisateur garde
  la main sur sa visibilite a tout moment, pas seulement au moment de publier.
- **Ce que la vitrine accepte** (decision du 2026-10-07) : un evenement publie, ouvert et a venir
  (`Event::missingBeforeAnnouncing()`). **Un visuel n'est pas exige** (decision du 2026-10-08) : sans
  lui, la carte dessine une affiche a partir du titre et de la date, sur un degrade. **Cloturer un evenement le retire de la vitrine**
  (`SaveEvent::close()`), et un evenement n'y apparait plus a sa fin (son debut quand elle manque) ou a la date limite des inscriptions, la premiere des deux (`Event::showcaseUntil()`, `showcase_events.listed_until`, `ShowcaseEvent::upcoming()`, decision du 2026-10-12) ; il reste joignable par son lien direct.
- **La vitrine ne lit pas les bases des locataires a chaque affichage.** Boucler sur chaque
  organisation et initialiser sa tenancy a chaque requete d'un visiteur anonyme ne passerait pas
  a l'echelle (CLAUDE.md, « Multi-locataire », le meme risque que pour une tache planifiee, ici
  sur le chemin critique d'une page publique). La vitrine lit une table centrale dediee, une
  ligne par evenement annonce, tenue a jour en ecriture par `SaveEvent` (et son retrait) chaque
  fois que `announced_at`, le nom, la date ou le visuel changent : le meme principe que
  `tenant_brandings`, une donnee lue a travers les locataires vit au centre, jamais reconstruite
  a la volee depuis N bases a chaque visite.
- **Le lien reste l'adresse complete avec jeton**, jamais un identifiant court ou sequentiel :
  la vitrine ne fait qu'exposer un lien que l'organisateur a deja choisi de rendre public, elle
  ne cree pas une seconde facon d'atteindre l'evenement. Aucun changement a la garantie
  existante (« Le jeton du lien public », plus haut) pour un evenement non annonce.
- **Vocabulaire.** « Vitrine » ou « evenements a la une » a l'ecran, jamais « annuaire » ni
  « repertoire » (jargon technique), et le nom de l'organisation apparait tel que
  `tenant_brandings.display_name` le donne, jamais le sous-domaine brut.
- **Permission dediee**, distincte de `events.update` : annoncer publiquement une organisation
  est une decision de visibilite, pas une simple modification de fiche.

### Reclamations des invites

Decision du proprietaire du projet (2026-10-09) : l'invite n'a aucun moyen de joindre l'organisation, et ses
coordonnees ne sont pas a divulguer. Un **formulaire** a la place, sur la page de son dossier.

- **L'invite ecrit, l'organisation le rappelle** au numero du dossier : aucune coordonnee de l'organisation
  n'est affichee. Sujet dans un catalogue ferme (`App\Enums\ClaimCategory`), message de 10 a 1 000 caracteres.
- **Le dossier se prouve par la signature du lien de retour** (`Registration::notificationToken()`, comparee en
  temps constant), jamais par un identifiant seul : route `public.registrations.claim.store`, 404 sinon.
- **Limites** : limiteur `guest-claim` (3 par heure, dossier plus IP) et 3 reclamations ouvertes au plus par dossier
  (`GuestClaim::MaxOpenPerRegistration`). Table `guest_claims` dans la base du locataire, supprimee avec l'inscription.
- **Cote organisation** : permission `registrations.claims` (Proprietaire et Tresorier d'office), liste paginee par le
  serveur sous l'evenement (`tenants.events.claims.index`, lien dans le menu de la carte et nombre de reclamations a
  traiter sur la carte), alerte `NotificationType::ClaimReceived`, « Marquer comme traitee » journalise. L'application
  ne repond pas : l'etat ne dit que « a traiter » ou « traitee ».

### Jeu de questions projete

Decision du proprietaire du projet (2026-12-06), spec `docs/superpowers/specs/2026-12-06-jeu-questions-design.md`.
Un QCM projete le jour J, joue sur les telephones des invites, un lot par question.

- **Un jeu par evenement** (`quizzes`), en manches et questions (choix unique, choix multiple, vrai ou faux),
  saisies ou importees (texte colle a etoiles, fichier Excel du modele), apercu avant tout enregistrement.
  Une question jouee ne se modifie plus. Permissions `quiz.manage` (preparer) et `quiz.host` (animer,
  gagnants) ; l'Hotesse a `quiz.host` d'office.
- **Un billet = un joueur**, lie a un telephone par un jeton d'appareil (32 octets, empreinte seule en base,
  cookie httpOnly limite a `/e/{jeton}/quiz`). Rejoindre : bouton « Jouer » de la page du billet, ou QR d'un
  billet imprime (`TicketResolver::fromToken`, le meme controle que le scan). Billet confirme, **passe a
  l'entree** sauf si l'organisation leve l'exigence. Un billet deja lie est refuse ; l'equipe le libere.
- **L'heure du serveur fait foi** : reponse acceptee jusqu'a la fin du temps plus deux secondes
  (`Quiz::GraceSeconds`), une seule par question. Choix multiple : tout ou rien.
- **Classement a points** (decision du 2026-12-10, a la place du tirage par question) : un point par bonne
  reponse a une question dont la reponse a ete affichee (`revealed_at`) ; a egalite, le plus petit temps cumule sur
  les reponses justes (`quiz_answers.response_ms`, `question_opened_ms`). Les trois premiers de chaque manche
  (« Afficher le podium », obligatoire avant la manche suivante), puis du jeu entier s'il y a plusieurs manches
  (`QuizRanking`, `QuizPodiums`). Podiums figes (`quiz_awards`), lots remis dessus ; seules les inscriptions
  encore confirmees y montent ; une meme personne peut monter sur plusieurs. Terminer avant la fin les etablit.
  La table `quiz_draws` de l'ancien tirage reste, sans usage. Chaque geste est journalise.
- **Jamais la bonne reponse avant la revelation** : `QuizStatePresenter` est le seul endroit qui la rend,
  et la revelation est refusee tant que des reponses sont encore acceptees.
- **Direct par Reverb**, canal public `quiz.{organisation}.{jeu}` (ce qui y passe est deja projete). Le
  telephone relit sa page en rechargement partiel a chaque reconnexion et demande son resultat a la
  revelation, etale sur une seconde. Les routes du jeu sont hors de `public-link` (toute une salle derriere
  le meme wifi) et chacune a son limiteur, jamais sur l'adresse seule.
- L'ecran projete (`events/quiz-host`) est aux couleurs de l'organisation et sans menu : exception voulue au
  back-office neutre, c'est ce que voit la salle.
- **Mode jeu** (`tenants.quiz-mode`, `/{organisation}/game-mode`, decision du 2026-12-07) : page sans menu, lien
  « Mode jeu » du menu pour `quiz.host`, qui ne liste que les jeux prets (nom, date, nombre de questions) ; l'ecran
  d'animation y ramene. L'animateur projette son ecran : rien du back-office (montants, inscrits, preuves) ne doit
  y apparaitre. Une page ajoutee au parcours de l'animateur suit la meme regle.
- **Duree** : par question, ou en une fois pour les questions cochees (une ou plusieurs manches) ou pour toutes
  (`SetQuizDurations`, decision du 2026-12-07) ; une question deja jouee garde la sienne.
- **Rejouer** : un jeu termine ne se relance pas (les tirages annonces restent vrais). Ses questions se copient a neuf
  dans le jeu d'un autre evenement non cloture (`CopyQuizQuestions`, par l'import : doublons refuses, tout ou rien ;
  decision du 2026-12-07), journalise des deux cotes.
- **Demonstration comme le jour J** (decision du 2026-12-08) : l'essai prend la demonstration par defaut ou, sur choix, une
  copie des questions importees (`rehearsal_source` real ; animer cet essai se confirme ; les N premieres au choix,
  5 proposees, vide : toutes), avec 0 a 50 cartes fictives (`quiz_rehearsal_cards`) a QR et une
  entree simulee, sans inscription ni passage reel. Avec des cartes, on rejoint en scannant la sienne (memes refus que
  le jour J) ; sans carte, avec un prenom. Un essai fait des vraies questions ne s'anime qu'avec `quiz.manage` (donne
  d'office au seul Proprietaire) ; la demonstration avec `quiz.host`.
- **Mes resultats** (decision du 2026-12-08) : une fois le jeu termine, le telephone montre les gains et les
  reponses du joueur (`QuizPlayerHistory`), et le bouton du billet devient « Voir mes resultats ». Seules les
  questions dont la reponse a ete affichee y figurent. Acces par le cookie ou par le
  lien signe du billet, **pendant 3 heures apres la fin du jeu** (`Quiz::ResultsVisibleHours`),
  puis plus rien.
- **Fin du jeu** (decision du 2026-12-08) : toutes les questions jouees et les podiums montres, l'ecran invite a terminer ;
  sortir par « Mode jeu » ou « Gagnants » propose « Terminer et quitter » ou « Rester » (fermer l'onglet n'a que le
  message du navigateur). Oublie, le jeu se termine seul apres 30 minutes (`EndFinishedQuizzes`, tache planifiee).
  Tant qu'il reste des questions, jamais.
- **Billet d'essai par WhatsApp** (decision du 2026-12-08) : chaque carte a un billet en ligne
  (`/quiz/trial/{code}/ticket/{carte}`) envoye par un lien `wa.me` depuis la page des cartes, sans appel a l'API ;
  il montre « Jouer » et la consigne, comme un vrai billet.
- **Ordre aleatoire** (decision du 2026-12-08, `quizzes.shuffle_questions`, desactive au depart) : les manches gardent
  leur ordre, la question suivante est tiree au lancement parmi celles de la manche en cours, la numerotation suit
  l'ordre joue (`Quiz::askedOrder()`, a utiliser partout ou un numero de question s'affiche), fige des la premiere
  question ; l'essai suit le reglage du vrai jeu.
- **Remise a zero apres des essais** (decision du 2026-12-08) : `php artisan convive:quiz-reset {organisation} {evenement}`
  (simulation sans `--force`), sur le serveur seulement, jamais depuis l'interface. Efface joueurs, reponses,
  tirages et lots remis, rend les questions non jouees et le jeu a l'attente ; manches, questions et journal
  restent. La regle « un jeu termine ne se relance pas » vaut toujours dans l'application.
- **La preparation est journalisee** (decision du 2026-12-07, `QuizAudit`) : reglage, manches (ajout, nom, ordre,
  suppression), questions (ajout, modification avec l'avant et l'apres, suppression), import et durees. Toute
  suppression passe par une confirmation qui nomme ce qui disparait.
- **Partie d'essai** (decision du 2026-12-07, accord explicite sur les deux changements de structure) : un second
  jeu par evenement (`quizzes.is_rehearsal`, unicite sur l'evenement et le drapeau), fait des questions de
  demonstration de `quiz.rehearsal.demo`, jamais des vraies. Les telephones la rejoignent par son QR
  (`/e/{jeton}/quiz/trial/{code}`, 32 octets) avec un prenom, sans billet (`quiz_players.ticket_id` nul,
  `display_name`), cookie a part (`convive_quiz_trial`). Memes ecran et gestes (`tenants.events.quiz.rehearsal.*`,
  le nom de la route dit quel jeu est anime) ; le tirage ne demande pas d'inscription, aucun lot, pas de page
  Gagnants. Recommencer change le code ; preparer et effacer sont journalises. `Quiz::forEvent()`,
  `existingFor()` et `Event::quiz()` ne rendent jamais l'essai : toute nouvelle lecture du jeu passe par eux.
- **Langue des questions** : celle de la saisie, jamais traduite (decision du 2026-12-07). L'exemple de l'import est
  le meme dans les deux langues.

### Entree sans scan

Decision du proprietaire du projet (2026-10-02) : quand le QR ne peut pas etre lu (ecran casse,
telephone eteint, billet oublie), l'agent retrouve l'invite sur l'ecran de scan par la reference
du dossier ou par son nom, puis valide son entree. Saisir le jeton a la main n'a pas de sens : il
est trop long.

- **Permission dediee `scan.manual`**, en plus de `scan.perform`. Le QR prouve que l'invite detient
  son billet ; un nom retrouve dans une liste ne prouve que la parole de l'agent. **Seul le
  Proprietaire la detient a l'ouverture d'un espace** (decision du 2026-10-02) : a lui de la
  confier depuis l'ecran des profils. Une hotesse qui ne l'a pas oriente l'invite vers un
  responsable, et l'ecran le lui dit.
- **Chaque entree sans scan previent** les porteurs de `audit.view`
  (`NotificationType::EntryWithoutScan`), avec le nom de l'agent et de l'invite : un agent qui
  ferait entrer des complices sous le nom d'invites pas encore arrives se voit le soir meme.
- **Memes regles qu'un billet scanne** : `ScanTicket::handleWithoutScan()` passe par le meme chemin
  d'admission (inscription confirmee, evenement non clos, une entree par billet, forcage sous
  `scan.force`). Jamais un second chemin qui ecrirait `TicketArrival` a sa facon.
- **Journalise comme tel** : `scan_events.manual`, affiche « Sans scan » dans les derniers passages.
- **Recherche bornee** (`FindTicketsForEntry`) : trois caracteres au moins, dix billets au plus,
  inscriptions confirmees de cet evenement seulement, limite de debit `scan`. Elle ne doit pas
  servir a lire la liste des invites depuis le telephone d'un agent.
- **En ligne seulement** : hors connexion, l'appareil ne detient pas la liste des invites, et ne
  doit pas la detenir.
- **Un refus sans scan n'alerte pas** comme une fraude : c'est une inscription annulee ou un
  evenement clos entre la recherche et la validation, pas un faux billet.

### Alertes de l'equipe sur la vie des evenements

Decision du proprietaire du projet (2026-10-12) : les alertes vont a **tous les membres, selon la
permission de leur profil** (`NotificationType::recipientPermission()`), l'acteur excepte.

- **Evenements** (permission `events.view`) : cree, publie, cloture (`SaveEvent`), termine et date
  limite d'inscription atteinte (`NotifyEventMilestones`, toutes les 15 minutes, une fois chacun :
  `ended_alerted_at`, `registrations_closed_alerted_at`). Une fin atteinte couvre la date limite. Un
  evenement cloture a la main ne declenche pas les alertes de fin.
- **Inscriptions** (permission `registrations.view`) : nouvelle inscription (`HoldRegistration`, pas
  une relance apres expiration, pas un evenement gratuit), inscription confirmee (preuve validee ou
  evenement gratuit), inscription annulee, arrivee en liste d'attente.
- **Regroupement** (`NotificationType::isGrouped()`, `SendAlert::toTenantMembersGrouped()`) : nouvelle
  inscription, inscription confirmee et liste d'attente fusionnent en une alerte non lue par
  evenement (« 12 nouvelles inscriptions »). Lue, la suivante en ouvre une nouvelle. Le courriel,
  si choisi, ne part qu'avec la premiere du groupe.
- Canal par defaut : dans l'application seulement.

### Protection anti-robot du formulaire d'inscription

Decision du proprietaire du projet (2026-10-03), a la place du code par SMS mis de cote :
**Cloudflare Turnstile**, gratuit, contre les robots qui rempliraient le formulaire pour bloquer
toutes les places (SECURITY.md C3). Ce n'est pas une protection contre le DDoS, qui se traite en
amont du serveur.

- **Reglage par evenement** `rule_bot_protection`, **active par defaut**, y compris sur les
  evenements existants. Sans les cles `TURNSTILE_SITE_KEY` et `TURNSTILE_SECRET_KEY`, rien n'est
  demande (`App\Support\BotCheck::appliesTo()`).
- **Le serveur verifie le jeton** (`App\Rules\PassesBotCheck`, champ `cf-turnstile-response`) aupres
  de Cloudflare. Un refus bloque l'inscription ; **Cloudflare injoignable la laisse passer**,
  journalise : une panne chez lui ne ferme pas les inscriptions, les autres protections restent.
- **CSP** : `https://challenges.cloudflare.com` n'entre dans `script-src` et `frame-src` que si les
  cles sont reglees. Un seul nom de domaine declare chez Cloudflare couvre tous les sous-domaines des
  organisations.
- Cloudflare figure dans la politique de confidentialite (adresse IP et informations techniques du
  navigateur).

### Recherche : sans accents, partout

Decision du proprietaire du projet (2026-10-02) : toute recherche ignore les accents et la casse.
« kouame » trouve « Kouamé ».

- **Cote serveur** : `App\Support\Search\UnaccentedSearch::apply($query, [colonnes], $terme)`,
  jamais un `like` direct. La comparaison s'ecrit `lower(unaccent(colonne)) like ?` : `unaccent`
  est native a PostgreSQL (extension a activer par migration le jour du basculement) et fournie a
  SQLite sous le meme nom a l'ouverture de chaque connexion (`AppServiceProvider`).
- **Cote client** : `normalizeForSearch()` de `resources/js/lib/search.ts`, jamais un
  `toLowerCase().includes()` direct.

### Plans : limites du plan et limites propres a une organisation

- **Quatre limites** par plan : evenements actifs, inscrits, membres, messages aux invites par mois
  (`max_messages_per_month`, SECURITY.md H5 : 1 000 pour Essentiel, 5 000 pour Association, aucune
  pour Institution, decision du 2026-10-02). Toutes se reglent depuis l'ecran des plans de la
  console ; `PlanCode` ne donne que les valeurs de depart.
- **Limites propres a une organisation** (`tenant_limits`, base centrale, decision du 2026-10-02) :
  ce qu'un devis a negocie pour elle seule, regle depuis sa fiche dans la console
  (`ManageOrganisation::setLimits()`, journal central). Une valeur remplace celle du plan et suit
  l'organisation d'un plan a l'autre ; une valeur nulle suit le plan.
- **Un seul endroit tranche** : `Tenant::limit('max_...')` (et `limitUnder()` pour un plan vise).
  Ne jamais lire `$tenant->plan()->max_...` pour appliquer ou afficher une limite : ce serait
  ignorer la limite propre a l'organisation.
- Une limite propre ne sait pas dire « illimite » sur un plan limite : on y met un grand nombre.

### Periode d'essai

Decision du proprietaire du projet (2026-10-02) : trente jours sur le plan Association, et tout
reste reglable, jusqu'a un essai sans fin.

- **Reglages dans `App\Settings\TrialSettings`** (`spatie/laravel-settings`, table `settings` de la
  base centrale) : ouvert ou ferme, duree en jours (nulle : sans fin), plan offert. Regles depuis
  l'ecran des plans de la console, journal central. `config('convive.trial')` ne donne que les
  valeurs de depart, posees une fois par `database/settings/`. Ne plus lire cette configuration
  ailleurs.
- **La duree ne vaut que pour les organisations ouvertes ensuite** : la date de fin est ecrite sur
  l'organisation a son ouverture (`tenants.trial_ends_at`) et se change sur sa fiche. Fermer l'essai
  ou changer le plan offert s'applique en revanche tout de suite a toutes les organisations a
  l'essai. Les organisations ouvertes avant le 2026-10-02 gardent un essai sans date de fin.
- **A l'echeance rien n'est supprime** : l'organisation retombe sur le plan par defaut, ses limites
  s'appliquent. `NotifyTrialDeadlines` (chaque jour a 8 h) previent les porteurs de `billing.view`
  sept jours avant, la veille, puis une fois l'essai echu ; une colonne « envoye a » par rappel,
  remises a zero quand l'editeur change la date.
- **Le menu du back-office affiche les jours restants** (`currentPlan.trialDaysLeft`).
- **En test** l'essai est ferme (`CONVIVE_TRIAL_ENABLED=false` dans `phpunit.xml`) ; un test qui en
  a besoin regle `TrialSettings` lui-meme.

### Acces du support : portee, prolongation, durees

Decisions du proprietaire du projet (2026-10-02), en plus de ce que dit README ecran 25.

- **Limite a un evenement, au choix de l'organisation** (`support_access_grants.event_id`, plus
  `event_name` pour l'historique : l'evenement vit dans une autre base). Le controle est en un seul
  endroit, `EnsureTenantMembership` : une route qui porte `{event}` doit porter le sien, sinon 404 ;
  la liste des evenements ne montre que lui ; tout autre ecran de l'organisation ramene a cette
  liste. **Un nouvel ecran lisible par le support qui ouvre une piece precise** (`{proof}`,
  `{registration}`) doit verifier qu'elle appartient a l'evenement de l'adresse, comme
  `PaymentProofController::ensureBelongsToEvent()` : c'est ce qui tient la limite.
- **Prolongation** (`ManageSupportAccess::extend()`) : le temps choisi s'ajoute a l'echeance, sans
  rouvrir l'acces. Plafond : jamais plus que la duree la plus longue proposee devant soi. Mot de
  passe redemande, ligne d'historique, courriel a la personne de l'equipe Convive.
- **Durees proposees** : `App\Settings\SupportSettings`, reglees depuis l'ecran Securite de la
  console (1, 4, 12, 24 heures au depart ; 72 heures au plus chacune). La constante
  `SupportAccessGrant::DurationsInHours` n'est plus que la valeur de depart.

---

## Comptes de versement

C'est la surface la plus attaquee du produit : changer discretement le numero affiche sur un
lien public detourne tout l'argent d'un evenement, et les invites deposent des preuves
parfaitement authentiques. Les controles sont ceux de `SECURITY.md` C1, aucun n'est optionnel.

- **Valeur vivante et valeur en attente.** Les colonnes `channel`, `account_number` et
  `holder_name` sont ce que voit l'invite. Les colonnes `pending_*` portent une modification
  demandee et pas encore active : c'est ce qui permet de **garder l'ancien numero affiche
  pendant le delai**.
- **Delai d'activation de 24 h** sur le canal, le numero et le titulaire. Le libelle, la
  consigne et l'activation prennent effet tout de suite : ils ne designent pas ou va l'argent.
- **Le delai part de la premiere publication d'un evenement payant** (decision du proprietaire du
  projet, 2026-10-07, precisee le 2026-10-16) : tant que l'organisation n'a publie aucun evenement
  avec un tarif au-dessus de 0, aucun invite ne voit de compte a qui verser (un evenement gratuit n'en
  montre aucun) ; creation et modification s'appliquent tout de suite, apres un apercu confirme
  (`confirmed`, exige par `SavePaymentAccount::applyImmediately()`), et l'alerte part quand meme.
  `Tenant::paymentAccountDelayApplies()` tranche, sur `tenants.first_published_at` (nom d'origine,
  garde : on ne renomme pas une colonne), pose par `Tenant::markFirstPaidPublication()` a la
  publication et a chaque enregistrement d'un evenement publie, donc aussi quand un evenement publie
  gratuit devient payant ; jamais retire : le delai reste meme une fois tous les evenements
  clotures. La confirmation de la premiere publication payante l'annonce. La migration
  d'organisation `2026_10_16_100000` a retire le delai aux organisations qui n'avaient publie que du
  gratuit. Creer un brouillon payant ne demarre rien : aucun invite ne voit encore de compte.
- **Un compte tout juste cree n'a pas de valeur vivante** (une fois le delai en vigueur) et
  n'apparait donc nulle part avant la fin du delai. Sans cette regle, il suffirait d'ajouter un compte plutot que d'en modifier
  un pour contourner le delai.
- **Un second Proprietaire peut lever le delai**, jamais celui qui a demande le changement.
  Sans cette seconde condition, un compte compromis se validerait lui-meme.
- **Re-authentification** (`RequirePassword`) sur toutes les routes.
- **Alerte immediate** a tous les porteurs de `tenant.payment_accounts`, avec l'ancien et le
  nouveau numero. C'est ce qui rend le delai utile : sans alerte, personne ne regarde pendant
  les vingt-quatre heures ou le changement peut encore etre annule.
- **Un changement reste signale sept jours** (`changedRecently()`).
- **Journal** avec l'avant et l'apres a chaque demande, validation et annulation.
- L'activation est appliquee par une **tache planifiee**, seul endroit qui bascule une valeur
  en attente vers la valeur vivante. Si la tache ne tourne pas, l'activation est en retard et
  l'ancien numero reste affiche : c'est le bon sens de defaillance pour de l'argent.
- Une tache qui doit balayer tous les locataires **boucle sur eux et pose le contexte**
  (`Tenant::asCurrent()`), jamais une requete large sur les bases.

Le second facteur TOTP est rejoue avant la modification (`EnsureRecentTwoFactorConfirmation`), l'alerte
part aussi par WhatsApp, et le tableau de bord porte un bandeau pendant sept jours apres un changement
(`paymentAccountNotice`).

### Mesure d'audience : pages commerciales seulement

Google Analytics (README, « Mesure d'audience ») ne mesure que l'accueil et la vitrine, apres
consentement. L'identifiant arrive en prop de page (`analyticsId`) de ces deux controleurs,
**jamais en prop partagee** : le back-office ne doit pas le recevoir. Une nouvelle page
commerciale le recoit a son tour et rend `SiteAnalytics` ; une page du back-office ou du parcours
invite, jamais (leurs adresses portent des organisations, des jetons et des signatures). Test :
`tests/Feature/AnalyticsTest.php`.

### Numeros de telephone : invites de tout pays, comptes de versement ivoiriens

Decisions du proprietaire du projet (2026-09-29) : d'abord Cote d'Ivoire seule, puis, le meme jour,
les invites de tout pays. Le telephone d'un invite ne sert qu'a le joindre (WhatsApp, code,
rappels) : le paiement passe par une preuve deposee, jamais par ce numero. Seuls les comptes de
versement restent ivoiriens. `App\Support\PhoneNumber` en est la seule source de verite, adossee a
`propaganistas/laravel-phone` (libphonenumber) pour les numeros etrangers.

- **Forme unique** E.164 (`+`, indicatif, numero), quelle que soit l'ecriture saisie (`07 07...`,
  `+225 07...`, `00225...`, `(+225)...`, `+33 6...`, `0033 6...`). Un numero sans indicatif est lu
  comme ivoirien : un numero etranger doit porter le sien. Le telephone d'un invite est enregistre
  sous cette forme (`PhoneNumber::normalize()` dans `prepareForValidation` des Form Requests
  publics, regle `GuestPhoneNumber`), et c'est elle qu'on envoie a WhatsApp. Sans elle, le meme
  telephone passait pour deux numeros et l'attente apres des reservations expirees se contournait
  en ajoutant ou retirant l'indicatif (SECURITY.md C3).
- **Saisie** : `PhoneField` (`react-phone-number-input`, liste des pays en shadcn Popover et
  Command, drapeaux SVG embarques, compatibles avec la CSP). Le pays preselectionne vient de
  `App\Support\VisitorCountry` : l'en-tete `CF-IPCountry` de Cloudflare, la Cote d'Ivoire a
  defaut. Un champ cache envoie la forme E.164 ; le serveur revalide quoi qu'il arrive.
- **Comparaison** toujours par `PhoneNumber::same()`, jamais sur la chaine brute : les lignes
  enregistrees avant cette regle gardent leur ecriture d'origine.
- **Comptes de versement** : ivoiriens seulement (`PhoneNumber::normalizeIvorian()`), et le
  prefixe doit correspondre au reseau du canal, declare sur
  `PaymentChannel::mobilePrefixes()` (Orange 07, MTN 05, Moov 01, Wave tout mobile). Un « 05 » sous
  Orange Money enverrait l'argent vers un numero MTN. Le numero est enregistre par paires
  (`+225 07 07 12 34 56`). Virement et especes gardent leur saisie libre.
- Ouvrir les comptes de versement a un autre pays est une decision produit, pas un ajout de
  prefixe : a redemander.

---

## Unites

Les unites (`ELIAKIM`, `QODESH`, `SENTINELLES`, `ELISHAMA`, `CHOSEN`, `ETAT MAJOR`, `Aucune`)
sont des **donnees de locataire**, pas des constantes du code : chaque organisation compose la
sienne. Elles sont creees a l'ouverture d'un espace, comme les profils, et librement
remaniables ensuite.

- `Aucune` est un **choix valide**, pas une absence de choix. Un champ vide bloque la
  validation, `Aucune` ne la bloque pas.
- **`Aucune` est protegee** (decision du proprietaire du projet, 2026-10-07) : toujours en
  derniere position (`Unit::scopeOrdered()`), ni renommee, ni desactivee, ni supprimee
  (`UnitPolicy`). Elle se reconnait a la colonne `units.is_none`, posee a sa creation, jamais a
  son nom.
- Une organisation conserve **au moins une unite** : sans elle, le formulaire d'inscription ne
  peut plus etre rempli.
- Une unite retiree de la liste se **desactive** (`is_active`) plutot que de se supprimer, pour
  ne pas casser l'historique des inscriptions deja prises.
- Unicite du nom dans la base du locataire : deux organisations peuvent avoir la meme unite, une
  seule organisation ne peut pas l'avoir deux fois.
- Permission dediee : `tenant.units`.

---

## Envois programmes et rappels

Etape 8 de « Ordre de construction » (README 2.7) : la carte d'invitation, envoyee a l'echeance
programmee de l'evenement, et les rappels (J-7, J-2, J-1 aux inscriptions sans preuve, jour J
moins 3 h aux billets valides).

### Email de l'invite : facultatif, pas dans le formulaire d'origine

Le formulaire d'inscription (README ecran 4, etape 4) ne demandait a l'origine que nom,
telephone, unite : aucune adresse email. Or 2.7 exige un envoi « par email et WhatsApp », rendu
impossible sans adresse a fournir. Decision du proprietaire du projet (etape 8) : **un champ
email facultatif sur l'ecran 4** (`registrations.email`, colonne nullable).

- WhatsApp reste le canal systematique : le telephone est deja obligatoire, aucune inscription
  n'en est jamais depourvue.
- L'email s'ajoute quand l'invite l'a renseigne. Pas de canal manquant a gerer : `via()` sur
  chaque notification l'inclut ou non selon que la route `mail` est posee.
- Rien a rattraper sur les inscriptions existantes : colonne nullable, aucune migration de
  donnees.

### WhatsApp derriere une interface dediee

`App\Contracts\WhatsAppSender` (une methode, `send(string $to, string $message)`), liee a
`App\Support\LogWhatsAppSender` dans `AppServiceProvider`. Ce palliatif ecrit dans le journal
applicatif, comme `MAIL_MAILER=log` par defaut : aucun identifiant WhatsApp Business API n'est
disponible, et aucun paquet n'est installe pour une implementation qui n'appellerait personne.
Le jour ou l'organisation fournit ses identifiants, seule cette liaison change, jamais les
Actions ni les notifications qui s'adressent au contrat.

**Services reels (decision du proprietaire du projet, 2026-10-03)** : `WHATSAPP_DRIVER` choisit
`twilio` (pour commencer) ou `meta` (API Cloud, en direct, le jour ou son compte Meta est pret),
sans toucher au code ; vide ou sans identifiants, le journal. Les deux connecteurs
(`App\Support\WhatsApp\TwilioWhatsAppSender`, `MetaWhatsAppSender`) passent par le client HTTP de
Laravel, aucun paquet. Hors des 24 heures qui suivent un message de la personne, WhatsApp exige un
modele approuve : chaque notification declare le sien (`whatsAppTemplate()`, une cle et ses
variables dans l'ordre), et le modele reel se declare par reglage (`WHATSAPP_TEMPLATE_*` : identifiant
`HX...` chez Twilio, nom chez Meta). Textes a faire approuver : `docs/whatsapp-modeles.md`. Un refus
du service leve une exception : l'envoi echoue et se relance depuis la console. Un nouveau message
WhatsApp ajoute sa cle dans `config('services.whatsapp.templates')`, son texte dans ce document.

**SMS, pour le code de verification du telephone seulement** (decision du proprietaire du projet,
2026-10-03, Meta refusant les modeles d'authentification a une entreprise non verifiee) :
`App\Contracts\SmsSender`, canal `sms` (`App\Notifications\Channels\SmsChannel`, methode `toSms()`),
`SMS_DRIVER=orange` pour l'API SMS d'Orange Cote d'Ivoire (`App\Support\Sms\OrangeSmsSender`, client
HTTP de Laravel, jeton garde en cache), le journal sinon. Le code ne s'applique qu'aux numeros
ivoiriens (`PhoneVerification::appliesTo()`), et un meme numero n'en recoit que cinq par heure
(`PhoneVerification::MaxCodesPerHour`) : chaque SMS est paye. Aucun autre message ne passe par SMS
sans nouvelle decision.

**Verification du telephone par un message WhatsApp de l'invite** (decision du proprietaire du
projet, 2026-10-04), a la place du code envoye : Meta refuse le modele d'authentification a une
entreprise non verifiee, et le SMS est mis de cote. L'invite envoie, depuis son WhatsApp, un message
pre-rempli (`https://wa.me/<numero>?text=Code Convive : XXXXXXXX`) au numero de Convive ; Meta le
transmet a `webhooks/whatsapp` (`spatie/laravel-webhook-client`, configuration `whatsapp`, signature
`X-Hub-Signature-256` verifiee par `App\Support\WhatsApp\MetaSignatureValidator`) ;
`App\Actions\Registrations\ConfirmPhoneByWhatsApp` verifie que le code est en attente (table centrale
`whatsapp_phone_checks`, 8 caracteres, 10 minutes) **et que l'expediteur est le numero saisi**
(`PhoneNumber::sameAsWhatsAppId()`, ancien format ivoirien a 8 chiffres compris), puis repond a
l'invite dans la fenetre de 24 heures. La page de verification interroge le serveur toutes les trois
secondes (`usePoll`) et continue seule. Actif des que `WHATSAPP_BUSINESS_NUMBER`,
`WHATSAPP_WEBHOOK_VERIFY_TOKEN` et `WHATSAPP_META_APP_SECRET` sont regles
(`PhoneVerification::viaWhatsApp()`), le SMS sinon ; WhatsApp joint tous les pays, l'exemption des
numeros etrangers ne vaut que pour le SMS. L'appel recu est efface des qu'il est traite ; les appels en
echec partent avec `model:prune` apres trente jours.

Un canal de notification `whatsapp` (`App\Notifications\Channels\WhatsAppChannel`), enregistre
par `Notification::extend()` dans `AppServiceProvider` : point d'extension prevu par Laravel,
pas un envoi ad hoc depuis les Actions. Chaque notification qui veut ce canal expose une methode
`toWhatsApp()`, au meme titre que `toMail()`.

Les inscriptions ne sont pas des utilisateurs authentifies : aucun modele `Notifiable`. Les
notifications sont routees a la demande, `Notification::route('whatsapp', $registration->phone)
->route('mail', $registration->email)->notify(...)` ; `route('mail', null)` laisse simplement le
canal mail hors de `via()`, sans condition a ecrire a l'appel.

### Lien de retour vers l'inscription, sans le jeton de reprise

La carte et les rappels sont envoyes par une tache planifiee, souvent des jours apres la
creation de l'inscription. Le jeton de reprise (README ecran 5, section « Securite ») ne peut
pas servir a construire ce lien : seule son empreinte SHA-256 est stockee, le jeton en clair
n'a jamais touche la base au-dela de l'URL remise a l'invite au moment de l'inscription. Un
processus planifie ne peut donc pas le reconstituer.

`Registration::notificationToken()` calcule un HMAC-SHA256 deterministe sur l'identifiant de
l'inscription et `APP_KEY` : recalculable a l'identique a tout moment, jamais stocke nulle
part. `Registration::signedResumeUrl()` compose l'URL complete
(`/e/{jeton evenement}/register/{id}/link?signature=...`), verifiee par
`RegistrationController::link()` avec `hash_equals` (comparaison a temps constant). Un lien
altere ou pour une autre inscription recoit le meme 404 qu'un jeton de reprise inconnu.

Construction manuelle de l'URL, comme `Event::publicUrl()`, pas `route()`/`url()` ni le
middleware `signed` de Laravel : ces deux mecanismes deriveraient l'hote du lien de la requete
HTTP en cours, qui n'existe pas depuis une tache planifiee. Le sous-domaine du locataire vient
de `Tenant::current()`, comme partout ailleurs ou une URL publique complete se construit.

### Retrouver une reservation dont le lien est perdu

Decision du proprietaire du projet (2026-10-12) : sous le refus « une reservation est deja en cours
pour ce numero », un bouton « Retrouver ma reservation » (`public.registrations.recover`,
`App\Actions\Registrations\SendResumeLink`) renvoie le lien par WhatsApp (et courriel s'il existe).

- **Un lien neuf, pas le lien signe.** Le lien signe des rappels ne permet pas de finaliser : la
  page masque la relance et le depot de preuve sans jeton de reprise. L'action emet donc un
  **nouveau jeton de reprise** (l'ancien lien cesse de marcher, seule l'empreinte est stockee).
- **Envoye au telephone de la reservation**, jamais a celui qu'on saisit, et seulement pour une
  reservation avec decompte (`Held`), pas pour une preuve deposee. Reponse identique qu'un message
  soit parti ou non.
- **Envoi immediat, hors file** (`ResumeLink` n'est pas `ShouldQueue`) : le jeton en clair ne doit
  etre ecrit dans aucune file. Dans la meme transaction que le changement de jeton.
- Limiteur `resume-recovery` : 3 par heure et par numero, 10 par heure et par adresse IP. Compte dans
  le plafond mensuel de messages. Modele WhatsApp `resume_link` a faire approuver
  (`docs/whatsapp-modeles.md`).

### Relire avant de reserver, sans modifier ensuite

Decision du proprietaire du projet (2026-10-13) : l'invite **ne modifie pas** son inscription une fois
reservee (le telephone, le nombre de personnes et les tarifs touchent a la verification, aux places et
au montant). A la place, le bouton du premier formulaire ouvre une **fenetre de recapitulatif**
(`RegistrationReviewDialog`, `buildRegistrationRecap`) : nom, telephone, courriel, chaque personne avec
son unite et son tarif, total. « Modifier » revient au formulaire, « Confirmer et reserver » envoie. Les
champs obligatoires sont controles avant l'ouverture (`reportValidity`).

### Purger des inscriptions : tout l'evenement ou des lignes choisies

Decision du proprietaire du projet (2026-10-13). `PurgeRegistrations::handle($event, $only, $keepActiveHolds)`.

- **« Tout purger »** (bouton de la liste des inscrits) epargne les reservations dont le decompte
  tourne encore (`keepActiveHolds`) : un invite est peut-etre en train de payer. Les purges
  automatiques (echeance, epuisement) gardent leur comportement d'origine et les effacent.
- **Purge d'une selection** : cases a cocher (TanStack Table, `DataTable` prop `selection`), sur la page
  affichee seulement (25 au plus), seulement les dossiers non finalises (`RegistrationRow.purgeable`).
  Jamais une inscription validee ni une preuve en attente, meme si l'identifiant est envoye a la main.
  La confirmation nomme les dossiers et previent quand l'un a encore son decompte (`holdActive`).
- **Journal** : une ligne `registrations.purged`, avec les references des dossiers et jamais un nom
  ni un telephone.
- La page de verification WhatsApp a son propre limiteur (`verification-poll`, 30 par minute) : elle
  interroge le serveur toutes les trois secondes, le limiteur `resume` (10 par heure) la bloquait.

### Idempotence : une colonne « envoye a » par envoi, jamais un statut

Chaque envoi marque un timestamp sur la ligne concernee (`registrations.card_sent_at`,
`registrations.proof_reminder_j7_sent_at`, `..._j2_sent_at`, `..._j1_sent_at`,
`tickets.reminder_sent_at`) plutot que de deduire l'etat d'une date de reference : une tache
planifiee rejouee toutes les cinq minutes ne doit renvoyer ni la carte ni un rappel deja parti.
Meme principe que `public_token` ou `held_until` ailleurs sur ces modeles.

La carte est envoyee a deux endroits distincts, tous deux gardes par `card_sent_at` : depuis
`ValidatePaymentProof`, immediatement, quand l'echeance programmee de l'evenement est deja
passee au moment de la validation (« une inscription validee apres l'echeance est envoyee a la
validation », README 2.7) ; depuis la tache planifiee, pour toutes les inscriptions confirmees
avant cette echeance.

Les courriels destines aux invites utilisent un gabarit HTML aux couleurs de l'organisation
(`emails.guest.notification`, `GuestNotificationMail`) ; ceux de l'equipe (alertes, invitations)
gardent le gabarit par defaut des notifications Laravel.

---

## Sauvegardes

`spatie/laravel-backup`, lance par **`convive:backup`** et jamais par `backup:run` seul, qui
archiverait les fichiers sans aucune base.

- **Contenu d'une archive** : `backup-databases/` (la base centrale et celle de chaque
  organisation), `tenant-media/` (fichiers de marque) et `payment-proofs/` (preuves de paiement).
- **Les bases sont copiees par `App\Support\Backup\DatabaseSnapshots`**, pas par l'export du
  paquet : celui-ci ne connait que des connexions declarees d'avance, pas une base par
  organisation. **SQLite** : `VACUUM INTO`, coherent meme pendant une ecriture. **PostgreSQL** :
  `pg_dump` base par base, format personnalise, sans proprietaire ni droits (`central.dump`,
  `tenant_<ULID>.dump`) ; le programme se regle par `PG_DUMP_BINARY`, sa version doit etre au moins
  celle du serveur, le mot de passe passe par `PGPASSWORD`. Les copies sont retirees du serveur des
  que l'archive est faite ; un autre moteur est refuse.
- **Planification** (`routes/console.php`) : sauvegarde a 2 h 30, menage a 3 h 30, surveillance a
  6 h. Conservation : tout pendant 7 jours, puis une par jour, par semaine, par mois, **un an au
  plus** et aucune archive annuelle (`config/backup.php`). C'est le temps pendant lequel une
  organisation effacee peut encore figurer dans une archive : annonce a qui supprime la sienne,
  garde par `BackupRetentionTest`.
- **Destination** : le disque `backups` (`storage/app/backups`) par defaut, donc sur le serveur de
  l'application. Il protege d'une erreur de manipulation, pas de la perte du serveur : en
  production, `BACKUP_DISK` designe un stockage exterieur et `BACKUP_ARCHIVE_PASSWORD` chiffre
  l'archive. L'ecran de sante technique le rappelle tant que ce n'est pas fait.
- **Alertes** : seuls les echecs previennent, a l'adresse `CONVIVE_ALERT_EMAIL`. Sans elle, aucun
  courriel ne part et l'etat ne se lit que sur l'ecran de sante technique.
- **Restauration** : a la main, application arretee. Extraire l'archive, puis remettre
  `tenant-media/` et `payment-proofs/` dans `storage/app/`, et les bases :
  - **SQLite** : `central.sqlite` et les fichiers des organisations (`tenant<numero>.sqlite` et
    `tenant_<ULID>.sqlite`, sous le nom enregistre sur chacune) dans `database/`.
  - **PostgreSQL** : pour chaque copie, creer la base vide du meme nom (`central` correspond a la base
    centrale de `DB_CENTRAL_DATABASE`), puis `pg_restore --no-owner --dbname=<base> <copie>.dump`, avec
    le role de l'application. Le nom d'une base d'organisation est celui de `tenants.tenancy_db_name`.
  Enfin `php artisan tenants:migrate`. Aucun bouton de restauration dans la console : ecraser
  toutes les bases ne se fait pas d'un clic. Exercice fait le 2026-10-14 : les deux copies d'essai
  se relisent avec leurs 38 et 34 tables.

---

## Surveillance : taches planifiees et files

`spatie/laravel-health`, controles declares dans `App\Providers\HealthServiceProvider`, lus par
l'ecran de sante technique de la console (README ecran 31).

- **Controles** : planificateur vivant, taches planifiees, traitement de la file, envois en echec,
  base centrale, Redis, espace disque. Le planificateur les joue chaque minute ; l'ecran les rejoue
  a l'affichage (un resultat garde en cache serait celui d'avant la panne).
- **Releve des taches** (`scheduled_task_runs`, base centrale) : tenu par
  `App\Support\Health\ScheduledTaskRecorder` a partir des evenements du planificateur de Laravel
  (debut, fin, echec, tache ecartee). « En retard » et « en echec » ne sont pas stockes, ils se
  lisent sur les dates (`ScheduledTaskRun::state()`), avec cinq minutes de marge. Le releve ne doit
  jamais empecher une tache de tourner : chaque ecriture est protegee par `rescue()`.
- **Une nouvelle tache planifiee porte une `description()`** : c'est son nom dans le releve. Sa
  traduction va dans `console.health.task_labels`, sous la cle `Str::slug(description, '_')`, dans
  les deux langues ; sans traduction, l'ecran affiche la description telle quelle.
- **Envois en echec** : lus sur `queue.failer`, relances (`queue:retry`) ou ecartes depuis la
  console, gestes journalises. `config/queue.php` range les echecs dans la base **centrale**, la
  seule a porter `failed_jobs`.
- **Alertes** : un controle en echec ecrit a `CONVIVE_ALERT_EMAIL`, une fois par heure au plus. La
  meme adresse recoit les echecs de sauvegarde. Sans elle, rien ne part.
- **Limite a connaitre** : un planificateur arrete ne peut pas envoyer sa propre alerte. Seul un
  service exterieur appele a chaque passage (`SCHEDULE_HEARTBEAT_URL`) previent d'un arret complet ;
  d'ici la, l'arret ne se voit que sur l'ecran.
- **Journal applicatif** (`storage/logs`) : un fichier par jour (`LOG_STACK=daily`), garde 14 jours
  (30 en production), niveau `warning` en production. Jamais `single`, fichier unique sans limite.
  Un 404 attendu (sous-domaine inconnu) n'y ecrit rien (`dontReport` dans `bootstrap/app.php`), et
  les tests n'y ecrivent pas (`LOG_CHANNEL=null`). Ce qui doit se voir va dans un journal de
  l'application (audit, journal central, ecran Securite), pas seulement dans ce fichier.
- **En production**, le serveur doit faire tourner `php artisan schedule:run` chaque minute (cron)
  et un processus `php artisan queue:work` surveille (Supervisor ou equivalent).

---

## Documents juridiques

Politique de confidentialite, conditions d'utilisation et mentions legales : `/confidentialite`,
`/conditions`, `/mentions-legales`, domaine central, lies depuis le pied du site, la creation de
compte et le formulaire d'inscription de l'invite.

- **Les textes sont dans `lang/{fr,en}/legal.php`**, lus cote serveur par
  `App\Support\LegalDocument` et passes en props : le groupe n'est pas dans
  `HandleInertiaRequests::TranslationGroups`, il alourdirait chaque page.
- **Ils decrivent ce que le code fait reellement.** Une duree ou une regle qui change dans le code
  (delai d'effacement, conservation des sauvegardes ou du journal, duree de session, prestataire,
  donnee collectee) se change dans les deux langues **dans le meme commit**, et
  `LegalDocument::Version` avance. `LegalPagesTest` accroche les durees annoncees aux constantes.
- **L'identite de l'editeur et de ses prestataires vient de `config('convive.legal')`**, jamais d'un
  texte en dur. Une valeur vide s'affiche « [a completer] », et `convive:production-check` refuse
  de partir en production tant qu'il en reste une ou que `CONVIVE_LEGAL_REVIEWED` n'est pas vrai.
- **Ces textes ne sont pas un avis juridique** : rediges a partir du fonctionnement du service, ils
  restent a faire relire par un juriste. Aucun bandeau ne le dit sur les pages (decision du
  proprietaire du projet, 2026-10-02) ; seule la verification de production le rappelle.
- **L'acceptation est gardee** : `users.terms_accepted_at` et `users.terms_version`, poses a la
  creation du compte, case obligatoire.
- **Roles** : l'organisation est responsable du traitement des donnees de ses invites, l'editeur
  est son sous-traitant ; l'editeur est responsable pour les comptes, la facturation et le site.

---

## Animation et site produit

Le site produit est la vitrine commerciale, il doit avoir le niveau de finition d'un site
d'editeur de logiciel. Le back-office reste sobre.

Outils :

- **Framer Motion** pour les transitions d'interface : entrees en cascade, changements d'etat,
  transitions de page Inertia, panneaux et dialogues. C'est le choix par defaut dans React.
- **GSAP** avec ScrollTrigger pour les sequences liees au defilement du site produit :
  reveler des sections, epingler un bloc, faire progresser une demonstration, compter des
  chiffres. GSAP n'est charge que sur les pages publiques.
- **Three.js** uniquement si une scene tridimensionnelle apporte quelque chose, par exemple un
  plan de salle en volume ou un billet qui pivote. Chargement paresseux, jamais sur le chemin
  critique, toujours avec une image de repli.

Principes :

- **Le mouvement sert la comprehension.** Il explique une hierarchie, une causalite, un
  changement d'etat. Rien qui decore sans expliquer.
- **Sobriete.** Durees de 0.2 a 0.6 s, courbes douces, deplacements de faible amplitude,
  opacite et translation plutot que rotation et rebond.
- **Une seule animation dominante par section.** Le regard n'a jamais deux choses a suivre.
- **Le produit comme heros.** Montrer les artefacts reels, billet, decompte de reservation,
  file de preuves, plan de salle, plutot que des illustrations abstraites.
- **Performance.** Animer uniquement `transform` et `opacity`, viser 60 images par seconde,
  respecter `prefers-reduced-motion` en desactivant tout mouvement non essentiel, ne jamais
  bloquer l'affichage du premier contenu.
- **Accessibilite.** Aucun contenu visible uniquement apres une animation. Le texte reste
  lisible et selectionnable sans mouvement.
- Reperes de composition : hero pleine largeur sur fond encre avec titre serre, chiffres cles
  en bandeau, grille de cartes asymetrique, frise d'etapes numerotees, tarifs avec un palier
  mis en avant, bande de conclusion.

---

## Securite : exigences non negociables

- **Isolation des locataires** : une base de donnees physiquement separee par organisation
  (`stancl/tenancy`, voir « Multi-locataire »), plus une verification dans les Policies ; les
  tables centrales (`tenant_members`, `tenant_invitations`, `tenant_brandings`, `domains`) gardent
  un `tenant_id` et un scope explicite. Un acces croise renvoie 404, jamais 403, pour ne pas
  divulguer l'existence de la ressource.
- **Autorisation systematique** : `authorize()` ou middleware `can` sur chaque route du
  back-office. Aucune verification de role uniquement cote client.
- **Concurrence** : calcul des places et creation d'une reservation dans une transaction avec
  `lockForUpdate()` sur l'evenement, plus une contrainte d'unicite en base contre la double
  attribution d'un siege.
- **Idempotence** : cle d'idempotence sur la soumission de preuve et sur la validation, pour
  qu'un double clic ou un rejeu reseau ne cree pas deux enregistrements.
- **Fichiers deposes** : type MIME et extension verifies cote serveur, taille limitee a 5 Mo,
  images reencodees pour supprimer les metadonnees, stockage hors racine web, acces par URL
  signee expirante.
- **Liens de reprise et de liste d'attente** : jeton aleatoire de 32 octets minimum, stocke
  hache, a usage limite et expirant. Aucun identifiant sequentiel devinable dans une URL
  publique.
- **Limitation de debit** : connexion, 2FA, lien public d'inscription, soumission de preuve,
  scan. Verrouillage progressif apres echecs repetes.
- **Protection standard** : CSRF sur toutes les mutations, echappement par defaut, requetes
  preparees uniquement, en-tetes de securite (CSP stricte, HSTS, `X-Frame-Options`,
  `Referrer-Policy`), cookies `Secure` et `HttpOnly`.
- **Secrets** en variables d'environnement uniquement, jamais dans le depot, rotation possible
  sans redeploiement.
- **Journal d'audit inalterable** : ecriture seule, avec acteur, action, ressource, adresse IP
  et agent utilisateur, conservation 24 mois. Donnees personnelles minimisees, procedure de
  suppression sur demande prevue.
- **QR** : jeton signe par cle **asymetrique (Ed25519)**, lie a un locataire et a un evenement,
  invalide apres cloture de l'evenement. Signature asymetrique et non HMAC : le scan fonctionne
  hors ligne, l'appareil de l'agent ne doit jamais detenir de secret de signature, seulement la
  cle publique de verification (voir `SECURITY.md` C2).

Regle generale : **toutes les regles metier de `README.md` section 2 sont appliquees cote
serveur.** L'interface ne fait que les refleter ; elle ne les remplace jamais.

La modelisation de menaces detaillee, les controles obligatoires et la grille de test avant
mise en production sont dans **`SECURITY.md`**. Les points critiques a ne pas contourner :
signature **asymetrique** des jetons QR (l'appareil hors ligne ne detient jamais de secret),
re-authentification forte et delai d'activation sur tout changement de compte de versement,
verification du numero avant reservation pour empecher l'epuisement automatise des places,
et interdiction de tout moteur de gabarit evaluateur sur une chaine fournie par un locataire.

---

## Design et experience utilisateur

- Style epure, flat, anime sobrement. Fond `oklch(0.965 0.004 60)`, cartes blanches sans
  bordure ni ombre, accent indigo `oklch(0.52 0.13 262)`, encre `oklch(0.17 0.006 60)`.
- Les couleurs de **marque** du locataire s'appliquent uniquement au parcours invite, au billet
  et aux messages. Le back-office reste neutre.
- Typographie sans-serif systeme pour l'interface. Playfair Display et Cormorant Garamond
  reserves aux billets et aux liens d'invitation.
- Cibles tactiles au minimum 44 px, contraste du texte au moins 4.5:1, grilles en
  `minmax(0, 1fr)` pour eviter les debordements, transitions de 0.15 a 0.35 s.
- Francais par defaut, anglais complet sur le parcours invite, montants en francs CFA.

Principes a tenir :

- **Un ecran, une decision.** Le parcours invite est sequence en etapes numerotees qui
  indiquent ou se passe l'action, y compris quand elle a lieu hors de l'application.
- **Etats complets pour chaque vue** : chargement, vide, erreur, succes, permission refusee,
  hors ligne. Un ecran vide explique quoi faire.
- **Champs obligatoires signales** (decision du proprietaire du projet, 2026-10-07) : asterisque
  rouge par `<Label required>` (ou `required` sur `LabelWithHelp` et les `Field` des formulaires),
  le lecteur d'ecran lisant « obligatoire » (`RequiredMark`), et la legende `RequiredFieldsNote` en
  tete d'un formulaire de plusieurs champs. Ce qui est obligatoire se lit dans la Form Request, jamais
  devine : un champ exige seulement a la publication n'a pas d'asterisque, il porte la marque
  « pour publier » (`forPublishing` de `LabelWithHelp`, `PublishMark`), et la page de l'organisation
  nomme ce qui manque encore, sous-domaine compris (decision du 2026-10-07). Pas d'asterisque sur les
  pages de connexion, mot de passe oublie, confirmation et reinitialisation du mot de passe.
- **Messages d'erreur utiles** : ce qui s'est passe et l'action suivante, jamais un code
  technique. Les erreurs de formulaire sont attachees au champ concerne.
- **Retour immediat** sur chaque action : etat de chargement sur les boutons, confirmation
  brieve, mise a jour optimiste seulement quand l'echec est reversible.
- **Rien de destructif sans confirmation** : purge manuelle, rejet de preuve, suppression d'un
  membre. La confirmation rappelle la consequence exacte.
- **Accessibilite** : navigation clavier complete, focus visible, roles ARIA fournis par les
  composants headless, aucune information portee par la couleur seule, respect de
  `prefers-reduced-motion`.
- **Mobile d'abord** sur le parcours invite et le scan, densite plus elevee sur le back-office.
  Aucune largeur fixe, grilles qui se replient.
- **Animation utile** : elle explique un changement d'etat, elle ne decore pas.
- **Pas de jargon** dans les textes affiches. L'invite ne lit ni statut technique ni nom de
  table de base de donnees.

---

## Internationalisation

L'application est multilingue. **Francais par defaut**, anglais complet sur le parcours
invite. Aucun texte affiche n'est ecrit en dur dans le code : ni en PHP, ni en TSX.

### Ou vivent les textes

| Fichier                                                                         | Contenu                                                      |
| ------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| `lang/{fr,en}/common.php`                                                       | actions et etats partages : enregistrer, annuler, chargement |
| `lang/{fr,en}/navigation.php`                                                   | menus, fil d'ariane, libelles de navigation                  |
| `lang/{fr,en}/account.php`                                                      | connexion, inscription, 2FA, profil, securite, apparence     |
| `lang/{fr,en}/tenants.php`                                                      | organisations, membres, invitations                          |
| `lang/{fr,en}/organisation.php`                                                 | identite legale, marque, sous-domaine                        |
| `lang/{fr,en}/profiles.php`, `permissions.php`                                  | profils et catalogue de permissions                          |
| `lang/{fr,en}/legal.php`                                                        | documents juridiques, lus cote serveur seulement             |
| `lang/{fr,en}/{auth,validation,passwords,pagination,http-statuses,actions}.php` | traductions du framework, fournies par `laravel-lang/common` |

Les fichiers du framework sont **generes**, pas ecrits a la main : `php artisan lang:add <code>`
pour une nouvelle langue, `php artisan lang:update` pour les mettre a jour. Ne pas y ajouter de
cle applicative, elle serait ecrasee. Les groupes applicatifs portent des noms qui n'entrent
jamais en collision avec ceux du framework.

### Regles

- Les **cles sont en anglais**, en notation pointee et semantique : `tenants.flash.created`,
  `account.login.submit`. Les **valeurs** sont dans la langue concernee.
- Toute nouvelle cle est ajoutee **dans les deux langues** dans le meme changement. Une cle
  presente d'un seul cote est un bogue, pas un travail en cours.
- Cote serveur : `__('groupe.cle')`, avec des parametres nommes (`:name`), jamais de
  concatenation.
- Cote client : le hook `useTranslation()` fournit `t('groupe.cle', { name })`. Hors composant
  React, par exemple dans un `Page.layout`, utiliser `translate(translations, 'groupe.cle')`,
  les props partagees etant disponibles dans la forme fonction du layout.
- Une cle absente rend la cle elle-meme. C'est voulu : le trou se voit a l'ecran et en test.
- Seuls les groupes listes dans `HandleInertiaRequests::TranslationGroups` sont envoyes au
  navigateur. `validation.php` et consorts restent cote serveur : ils n'ont rien a faire dans
  la charge utile d'une page.
- Le mot **tenant** est du jargon : a l'ecran, c'est toujours **organisation**.

### Resolution de la langue

`App\Http\Middleware\SetLocale` tranche dans cet ordre :

1. le parametre `?lang=` s'il designe une langue servie, et il est memorise en session ;
2. la langue memorisee en session ;
3. l'en-tete `Accept-Language`, **uniquement pour un visiteur non authentifie** : le
   back-office reste en francais tant qu'un membre n'a pas choisi explicitement ;
4. le francais.

Le catalogue des langues servies est `App\Support\Locale::supported()`. Une langue absente de
ce catalogue est ignoree, y compris via `?lang=` et via le selecteur : le parametre n'est
jamais transmis tel quel a `App::setLocale()`.

Le composant `LocaleSwitcher` ecrit le choix en session via `PUT /locale` plutot que de
trainer un `?lang=` dans toutes les URL.

### Ce qui n'est pas couvert ici

La traduction du **contenu saisi par un locataire** (nom d'evenement, gabarit de message) est
un autre sujet : elle se fera avec `spatie/laravel-translatable`, sur les colonnes concernees.
Les fichiers de `lang/` ne servent qu'a l'interface.

---

## Ordre de construction

1. Tenants, utilisateurs, roles, authentification et 2FA.
2. Formulaire d'organisation : marque et identite legale.
3. Creation d'evenement et lien public.
4. Inscription, accompagnateurs, unites, calcul du montant.
5. **Reservation, decompte, disponibilite, priorite, purge** : noyau critique, couvert par des
   tests de concurrence.
6. Depot de preuve, file de verification, validation, attribution des tables.
7. Billet, jeton QR, scan, journal des passages.
8. Envois programmes et rappels.
9. Exports, rapports, rapprochement CSV.
10. Notifications, abonnement et facturation.

Tests indispensables avant de considerer une etape terminee :

- Deux inscriptions simultanees sur la derniere place : une seule aboutit.
- Envoi de preuve apres expiration du decompte : refuse.
- Reprise de lien quand l'evenement est complet : refusee, dossier purge.
- Purge a l'echeance et a l'epuisement : places rendues, journal ecrit.
- Scan d'un billet deja utilise : signale, forcage trace.
- Requete d'un locataire sur les donnees d'un autre : impossible.
