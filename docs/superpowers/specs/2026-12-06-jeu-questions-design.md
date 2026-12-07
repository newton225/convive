# Jeu de questions projete pendant l'evenement

Conception validee en conversation avec le proprietaire du projet le 2026-12-06. Les points
marques **(choix de conception)** sont des propositions de l'assistant, a corriger a la relecture.

## Intention

Le jour de l'evenement, l'animateur projette un jeu de questions (QCM). Les invites presents
repondent depuis leur telephone ; a chaque question, un gagnant est tire au sort parmi les bonnes
reponses et recoit un lot. C'est une **fonctionnalite de Convive, pour toutes les organisations**,
rattachee a un evenement, et pas un outil pour un seul evenement.

Pourquoi dans Convive : Convive sait deja qui est dans la salle (un billet par personne, scan a
l'entree). C'est ce qui permet de reserver le jeu aux invites presents et de verifier le gagnant
a la remise du lot.

## Objectifs

- Saisir un jeu par evenement, en **manches** de questions, dans le back-office.
- Importer les questions **par collage de texte** et **par fichier Excel**, avec apercu avant
  enregistrement.
- Animer le jeu en direct sur un ecran projete ; les telephones suivent la partie sans recharger.
- Tirer au sort un gagnant par question, de facon incontestable et journalisee.

## Non-objectifs

- Pas de classement general ni de points de vitesse : le lot est par question.
- Pas de jeu a son rythme (manche ouverte dix minutes) : la partie est menee par l'animateur.
- Pas de jeu pour les personnes hors de la salle ni sans billet.
- Pas de gestion de stock des lots (nom, valeur) dans cette premiere version **(choix de
  conception)** : un lot est « le lot de la question ».

## Anti-objectifs (echec meme si cela fonctionne)

- Un invite reste chez lui joue depuis une photo du QR projete.
- Un meme billet joue depuis plusieurs telephones.
- La bonne reponse est lisible par un telephone avant sa revelation (reseau, charge utile, canal).
- Le tirage peut etre conteste : resultat non journalise, ou dependant du client.
- Le VPS (partage avec une autre application) sature pendant la partie.

## Regles du jeu, decidees

1. **Types de question** : choix unique (A a D), choix multiple (« selectionne toutes les bonnes
   reponses »), vrai ou faux.
2. **Choix multiple : tout ou rien.** Seule la combinaison exacte est juste.
3. **Qui joue** : un billet valide, **chaque personne du billet joue separement** (Convive emet
   deja un billet par personne, migration `2026_09_27_180000_make_tickets_per_person`). Un billet,
   un joueur, un telephone.
4. **Partie menee par l'animateur** : il lance la question, un compte a rebours court, les
   reponses se ferment a zero, la bonne reponse s'affiche, puis le tirage.
5. **Gagnant tire au sort** parmi les bonnes reponses recues avant la cloture. La rapidite ne
   compte pas.
6. **Un invite peut gagner plusieurs fois** : pas d'exclusion des gagnants precedents.
7. **Un seul gagnant par question, toujours.** Si personne n'a trouve, il n'y a pas de gagnant et
   le lot reste a l'organisation : **aucun report** sur la question suivante.

## Regles proposees par l'assistant, acceptees dans le deroule

- Seuls les **billets deja entres** (une ligne `ticket_arrivals`) peuvent jouer (confirme par le
  proprietaire du projet le 2026-12-06). C'est la barriere contre le joueur exterieur. Reglage du jeu pour lever cette
  condition sur un evenement sans scan a l'entree.
- **(choix de conception)** Duree reglable par question, 20 secondes par defaut (5 a 120).
- **(choix de conception)** Une seule reponse par billet et par question, sans retour en arriere.
- **(choix de conception)** L'heure du serveur fait foi pour la cloture, avec 2 secondes de
  tolerance pour le reseau.
- **(choix de conception)** Le joueur deja gagnant continue de jouer et de concourir.

## Approches considerees

| Approche | Pour | Contre |
| --- | --- | --- |
| Interrogation periodique (1 a 2 s) | aucun paquet, mecanisme deja en place (`usePoll`) | environ 330 requetes par seconde pour 500 invites sur un VPS partage ; jusqu'a 1,5 s d'ecart |
| **Laravel Reverb** (retenue) | poussee instantanee, presque aucune charge entre deux changements, mecanisme officiel de Laravel | deux paquets (`laravel/reverb`, `laravel-echo` plus `pusher-js`), un processus et un reglage nginx et CSP de plus |
| Flux SSE en PHP | aucun paquet | un processus PHP bloque par telephone : saturation, ecartee |

**Decision du proprietaire du projet (2026-12-06) : Reverb.** Installation des paquets autorisee
par cette decision (regle « demander avant d'ajouter » remplie). `pusher-js`, exige par `laravel-echo`
pour le protocole de Reverb, est accepte le 2026-12-06.

## Conception

### Donnees (base de l'organisation, `database/migrations/tenant/`)

Noms indicatifs, a ajuster au style du code.

- `quizzes` : un par evenement (`event_id` unique), `requires_arrival` (booleen, vrai), etat en
  direct : `phase` (enum `QuizPhase` : `idle`, `open`, `closed`, `revealed`, `drawn`, `ended`),
  `current_question_id`, `opened_at`, `closes_at`, `started_at`, `ended_at`.
- `quiz_rounds` : `quiz_id`, `name`, `position`.
- `quiz_questions` : `quiz_round_id`, `position`, `type` (enum `QuizQuestionType` : `single`,
  `multiple`, `true_false`), `prompt`, `duration_seconds`, `played_at` (pose au lancement).
- `quiz_options` : `quiz_question_id`, `label` (A, B, C, D ou Vrai, Faux), `text`, `is_correct`,
  `position`. Vrai et Faux sont deux options ordinaires, ce qui garde un seul chemin de correction.
- `quiz_players` : `quiz_id`, `ticket_id` (**unique par jeu**), `device_token_hash` (SHA-256),
  `joined_at`, `released_at`.
- `quiz_answers` : `quiz_player_id`, `quiz_question_id` (**unique ensemble**), `selected_option_ids`
  (json trie), `is_correct` (calcule au serveur a la reception), `received_at`.
- `quiz_draws` : `quiz_question_id` (unique), `winner_player_id` (nullable : personne n'a trouve),
  `eligible_count`, `drawn_by_user_id`, `drawn_at`. Ligne unique : un second clic ne retire pas.

Garde-fous :
- Une question deja jouee (`played_at`) n'est plus modifiable ni supprimable ; le reste du jeu oui.
- Au moins une option juste par question ; exactement une pour `single` et `true_false`.
- Supprimer un billet ou une inscription supprime ses `quiz_players` et reponses (minimisation).

### Ecrans du back-office

Sous `{tenant}/events/{event}/quiz`, avec lien depuis la fiche et le menu de la carte de
l'evenement (regle « Navigation »).

1. **Editeur** : manches (ajout, renommage, ordre), questions (type, enonce, options, bonnes
   reponses, duree). Formulaires `useForm` d'Inertia, validation Precognition.
2. **Importation** : collage de texte et fichier Excel, puis apercu ligne par ligne avec erreurs
   (aucune bonne reponse, type inconnu, deux bonnes reponses sur un choix unique, ligne
   incomplete) ; rien n'est enregistre avant confirmation. L'import **ajoute** au jeu existant
   **(choix de conception)**, jamais n'ecrase.
   - **Texte** : un titre de manche sur sa propre ligne, puis questions numerotees `1.`, options
     `A.` a `D.` ou lignes `Vrai` / `Faux`, bonne reponse marquee d'un `*` en fin de proposition.
     Type deduit : `Vrai`/`Faux` donne vrai ou faux ; plus d'une `*` donne choix multiple ; sinon
     choix unique. Un `*` au milieu d'une proposition est signale dans l'apercu, pas devine.
   - **Excel** (`maatwebsite/excel`) : colonnes `Manche`, `Question`, `Type` (`choix unique`,
     `choix multiple`, `vrai ou faux`), `A`, `B`, `C`, `D`, `Bonnes reponses` (`C`, `B, C, D`,
     `Vrai`), `Duree (s)` facultative. Modele vide telechargeable. Limiteur des imports existant.
3. **Animation (ecran projete)** : page plein ecran, aux couleurs de la marque de l'organisation
   (exception assumee a « back-office neutre » : c'est ce que voit la salle). Affiche enonce,
   options, compte a rebours, nombre de reponses recues, QR permanent dans un coin. Commandes :
   lancer la question suivante, clore plus tot, reveler, tirer au sort, passer a la manche
   suivante, terminer. **(choix de conception)** Commandes sur la meme page, dans une barre
   masquable et au clavier ; pas de telecommande sur un second appareil dans cette version.
   Revelation : bonne reponse et nombre de joueurs qui l'ont trouvee. Tirage : defilement de noms
   (animation de presentation seulement, le gagnant est deja choisi par le serveur) puis nom et
   table du gagnant (nom seul pour un evenement sans tables). « Personne n'a trouve » sinon.
4. **Gagnants** : liste par question (question, nom, reference du billet, table), case « lot
   remis » journalisee **(choix de conception)**, pour que l'hotesse sache ce qui reste a remettre.
   Libere un joueur bloque (voir « Telephone »).

### Parcours de l'invite (domaine public de l'organisation)

- **QR projete unique pour toute la partie** : `/e/{jeton}/quiz`. Un invite qui arrive en cours
  de partie rejoint la question en cours.
- **S'identifier** **(choix de conception)** : le billet est le plus souvent sur le meme
  telephone, il ne peut pas se scanner lui-meme. Donc :
  - bouton **« Jouer »** sur la page du billet (lien signe deja existant, `Ticket::shareUrl()`),
    visible quand un jeu existe pour l'evenement ;
  - pour un billet imprime : scanner son QR avec l'appareil photo depuis la page du jeu
    (`@zxing/browser`, deja utilise par l'ecran de scan) ; le serveur verifie la signature Ed25519
    du billet.
  - Verifications : billet valide de cet evenement, inscription confirmee, arrivee enregistree
    si `requires_arrival`. Sinon un message qui dit quoi faire (« Faites scanner votre billet a
    l'entree »).
- **Telephone lie** : jeton d'appareil de 32 octets, garde hache en base, depose en cookie
  httpOnly limite au chemin du jeu. Un billet deja lie a un autre telephone est refuse avec
  « Ce billet joue deja sur un autre telephone, adressez-vous a l'accueil » ; l'equipe peut
  **liberer** le joueur depuis la page des gagnants (telephone perdu ou vide), geste journalise.
- **Ecrans** : attente (« La prochaine question arrive »), question (options, temps restant,
  valider), « Reponse enregistree », resultat (juste ou faux), « Vous avez gagne, presentez-vous
  avec votre billet », fin de partie, hors connexion (« reconnexion... »). Francais et anglais.
  Mobile d'abord, cibles de 44 px.

### Temps reel (Reverb)

- **Canal public par jeu**, nomme avec l'organisation pour ne jamais se croiser entre
  locataires : `quiz.{tenant_id}.{quiz_id}`. Public parce que tout ce qui y passe est deja
  projete dans la salle.
- **Evenements diffuses** (`ShouldBroadcastNow`, pas de file : la latence compte) :
  `QuizQuestionOpened` (enonce, options **sans** `is_correct`, `closes_at`, heure du serveur),
  `QuizQuestionClosed`, `QuizAnswerRevealed` (options justes, nombre de bonnes reponses),
  `QuizWinnerDrawn` (prenom et nom, table, ou personne), `QuizEnded`, plus le nombre de reponses
  recues, regroupe au plus une fois par seconde pour l'ecran projete.
- **Le resultat personnel** (juste, faux, gagne) n'est pas sur le canal public : le telephone le
  demande au serveur a la revelation (une requete par joueur, etalee de 0 a 1 s au hasard pour
  eviter un pic).
- **Reprise** : a la connexion et a chaque reconnexion, le telephone demande l'etat courant
  (`GET`), puis suit le canal. Le compte a rebours se calcule sur `closes_at` corrige du decalage
  entre l'heure du serveur et celle du telephone.
- **Multi-locataire** : la diffusion part d'une requete deja dans le contexte du locataire ;
  aucune tache sans `tenancy()->initialize()`.

### Reponses et tirage, cote serveur

- `POST /e/{jeton}/quiz/answers` : joueur reconnu par son jeton d'appareil, question ouverte,
  recue avant `closes_at` plus 2 s, options appartenant a la question, une seule fois
  (contrainte unique ; un rejeu renvoie la reponse deja enregistree, sans erreur).
- **Tirage** (`DrawQuizWinner`, Action) : sous verrou (`Cache::lock` par jeu, plus la contrainte
  unique de `quiz_draws`), parmi les reponses justes de la question, `random_int`. Journal
  d'activite : question, nombre d'eligibles, gagnant, acteur.
- **Machine a etats** du jeu (`QuizPhase`) appliquee au serveur : un geste hors de son etat est
  refuse (on ne tire pas avant la revelation, on ne lance pas une question pendant qu'une autre
  est ouverte).
- **Evenement** : jeu animable seulement sur un evenement publie, non cloture. Un evenement
  cloture ferme le jeu.

### Limiteurs (nommes, a ajouter a la table de `CLAUDE.md`)

| Point d'entree | Limite proposee | Cle |
| --- | --- | --- |
| Rejoindre le jeu | 10 par minute | billet plus adresse IP |
| Repondre | 30 par minute | jeton d'appareil |
| Etat et resultat | 60 par minute | jeton d'appareil |

Les pages du jeu sont retirees de `public-link` et comptees contre leurs propres limiteurs (regle
du 2026-10-13 sur les pages qui interrogent seules). Attention : toute une salle sort par quelques
adresses IP (Wi-Fi de la salle, operateur mobile) ; aucune limite par IP seule.

### Permissions

Nouveau domaine `Quiz` dans `TenantPermissionDomain` :
- `quiz.manage` : creer, modifier, importer les questions.
- `quiz.host` : animer (ecran projete, commandes, tirage, lots remis, liberer un joueur).

Le Proprietaire detient les deux. **L'Hotesse recoit `quiz.host` d'office** (decision du
proprietaire du projet, 2026-12-06) : profil de base fige, donc ajoute a `StarterProfile` et rendu
aux organisations existantes par `tenants:sync-permissions`.

### Deploiement

- Service `reverb` dans `docker-compose.prod.yml` (`php artisan reverb:start`), redemarre
  automatiquement ; nginx de l'hote proxifie le WebSocket sur `app.devultraapp.com` (en-tetes
  `Upgrade` et `Connection`).
- CSP : ajouter l'adresse `wss://` de Reverb a `connect-src`, et rien d'autre.
- Sante technique : controle « Reverb joignable » dans `HealthServiceProvider`.
- Variables `REVERB_*` en environnement, jamais dans le depot ; `.env.example` complete.

### Documents a mettre a jour (avec accord du proprietaire)

- `README.md` : ajouter l'ecran et les regles du jeu (regle « signaler, ne jamais corriger seul » :
  proposer le texte, attendre la validation).
- `CLAUDE.md` : section « Jeu de questions », limiteurs, paquets Reverb.
- Documents juridiques : rien de nouveau n'est collecte hors du billet ; verifier que le texte
  sur les donnees des invites couvre les reponses au jeu.

### Tests (Pest, test avant le code)

A ecrire en premier, sans les executer sans accord explicite du proprietaire :
- reponse refusee apres cloture (au-dela de la tolerance) ; acceptee juste avant ;
- choix multiple : combinaison exacte juste, toute autre fausse ;
- un billet, un telephone ; un billet non entre refuse quand `requires_arrival` ;
- tirage parmi les justes seulement ; aucun gagnant si personne n'a trouve ; second tirage refuse ;
- la bonne reponse n'apparait dans aucune charge utile avant la revelation ;
- autorisation de chaque route (`quiz.manage`, `quiz.host`, refus, 404 pour une autre organisation) ;
- import texte et Excel : vos quatre series passent, et les erreurs attendues sont signalees.

## Laisse a l'ecrivain du code

Noms exacts des classes et des tables, decoupage des composants React, animation du tirage (dans
les regles de sobriete et `prefers-reduced-motion`), mise en page de l'ecran projete.

## Contenu de l'evenement du proprietaire (hors conception)

Ecarts releves entre les deux versions des questions transmises, a trancher avant l'import :
1. Serie 1, Q7, proposition A : « La jalousie » ou « La perseverance ».
2. Serie 3, Q8, proposition C : « Eunice » ou « Alphee » ; l'enonce dit « Quel homme » alors que
   Lois et Eunice sont des femmes.
3. Serie 3, Q6 D : un `*` en trop au milieu (« donne* ») ; l'apercu d'import le signalera.
4. Serie 4, Q6 : « les deux fils » ou « les fils ».
