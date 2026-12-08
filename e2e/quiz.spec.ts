import fs from 'node:fs';
import path from 'node:path';
import { devices } from '@playwright/test';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import { root } from './environment';
import { expect as baseExpect, test } from './support/fixtures';
import { signIn, state } from './support/helpers';

/**
 * Le jeu de questions de bout en bout, du billet a la fin de la partie (demande du 2026-12-08) :
 * import, partie d'essai, rejoindre depuis le billet et depuis le dossier, refus, ecran d'animation
 * et raccourcis, questions a une, plusieurs ou aucune bonne reponse, choix multiple et vrai ou faux,
 * reprise apres rechargement, billet libere, fin du jeu et remise des lots. Le direct passe par
 * Reverb, lance avec les tests. Le scan d'un QR par la camera n'est pas pilotable ici : il est
 * couvert par les tests du serveur.
 */
// Le serveur de test traite une requete a la fois : avec plusieurs telephones ouverts, ou une machine
// chargee, une reponse peut depasser les delais par defaut.
test.describe.configure({ mode: 'serial', timeout: 180_000 });
const expect = baseExpect.configure({ timeout: 20_000 });

type Guest = { context: BrowserContext; page: Page; name: string };

let ownerContext: BrowserContext;
let owner: Page;
let host: Page;
let awa: Guest;
let koffi: Guest;
const contexts: BrowserContext[] = [];

// La premiere serie : dix questions (sept a choix unique, une multiple, deux vrai ou faux).
const seriesOne = fs
    .readFileSync(
        path.join(root, 'tests', 'Fixtures', 'quiz', 'series.txt'),
        'utf8',
    )
    .split('Les profondeurs des Écritures')[0];

async function phone(
    browser: Browser,
    name: string,
    address: string,
): Promise<Guest> {
    const context = await browser.newContext({
        ...devices['iPhone 14'],
        locale: 'fr-FR',
        extraHTTPHeaders: { 'X-Forwarded-For': address },
    });
    contexts.push(context);

    return { context, page: await context.newPage(), name };
}

function quizPath(suffix = ''): string {
    const { tenantSlug, quizEventId } = state();

    return `/${tenantSlug}/events/${quizEventId}/quiz${suffix}`;
}

async function answer(guest: Guest, labels: string[]): Promise<void> {
    for (const label of labels) {
        await guest.page.getByTestId(`quiz-option-${label}`).click();
    }

    await guest.page.getByTestId('quiz-submit').click();
    await expect(guest.page.getByTestId('quiz-answered')).toBeVisible();
}

/** Lance la question suivante et attend qu'elle arrive sur les deux telephones. */
async function openQuestion(text: string): Promise<void> {
    await host.getByTestId('quiz-open-next').click();
    await expect(host.getByTestId('quiz-host-prompt')).toContainText(text);

    for (const guest of [awa, koffi]) {
        await expect(guest.page.getByTestId('quiz-prompt')).toContainText(text);
    }
}

async function closeAndReveal(): Promise<void> {
    await host.getByTestId('quiz-close').click();
    await expect(host.getByTestId('quiz-close')).toHaveCount(0);
    // Le bouton attend la fin de la tolerance et le montre, au lieu d'un clic sans effet.
    await expect(host.getByTestId('quiz-reveal')).toBeDisabled();
    await expect(host.getByTestId('quiz-reveal')).toBeEnabled();
    await host.getByTestId('quiz-reveal').click();
    // Le serveur de test traite une requete a la fois : avec plusieurs telephones, la reponse tarde.
    await expect(host.getByTestId('quiz-draw')).toBeVisible({
        timeout: 20_000,
    });
}

test.beforeAll(async ({ browser }) => {
    ownerContext = await browser.newContext({
        locale: 'fr-FR',
        viewport: { width: 1400, height: 1000 },
    });
    owner = await ownerContext.newPage();
    await signIn(owner);
});

test.afterAll(async () => {
    await Promise.all(contexts.map((context) => context.close()));
    await ownerContext.close();
});

test("l'organisateur importe la premiere serie par collage", async () => {
    await owner.goto(quizPath());
    await owner.getByTestId('quiz-import-open').click();
    await owner.getByTestId('quiz-import-text').fill(seriesOne);
    await owner.getByTestId('quiz-import-preview-submit').click();

    await expect(owner.getByTestId('quiz-import-row')).toHaveCount(10);
    await owner.getByTestId('quiz-import-confirm').click();

    await expect(owner.getByText('10 questions ajoutées.')).toBeVisible();

    // Les manches se reduisent et se redeploient.
    await expect(owner.getByTestId('quiz-question').first()).toBeVisible();
    await owner.getByTestId('quiz-rounds-collapse').click();
    await expect(owner.getByTestId('quiz-question')).toHaveCount(0);
    await owner.getByTestId('quiz-rounds-expand').click();
    await expect(owner.getByTestId('quiz-question').first()).toBeVisible();
});

test("la partie d'essai se joue avec les questions importees, sans toucher au vrai jeu, puis s'efface", async ({
    browser,
}) => {
    await owner.goto(quizPath());
    // La demonstration est proposee par defaut : choisir ses questions est un geste.
    await owner.getByTestId('quiz-rehearsal-source').click();
    await owner
        .getByRole('option', { name: 'Mes questions importées' })
        .click();
    // Un essai court : les trois premieres questions seulement.
    await owner.getByTestId('quiz-rehearsal-limit').fill('3');
    await owner.getByTestId('quiz-rehearsal-cards').fill('0');
    await owner.getByTestId('quiz-rehearsal-prepare').click();
    await expect(owner.getByTestId('quiz-rehearsal-status')).toContainText(
        '3 questions',
    );

    // Avec ses vraies questions, animer l'essai se confirme.
    await owner.getByTestId('quiz-rehearsal-host').click();
    await expect(
        owner.getByTestId('quiz-rehearsal-host-confirm'),
    ).toBeVisible();
    await owner.getByRole('button', { name: 'Annuler' }).click();

    const screen = await ownerContext.newPage();
    await screen.goto(quizPath('/rehearsal/host'));
    await expect(screen.getByTestId('quiz-host-rehearsal')).toBeVisible();
    await expect(screen.getByTestId('quiz-rehearsal-ribbon')).toBeVisible();
    const joinUrl = await screen.getByText(/\/quiz\/trial\//).innerText();

    const tester = await phone(browser, 'Testeur', '10.88.1.10');
    await tester.page.goto(joinUrl);
    await tester.page.getByTestId('quiz-rehearsal-name').fill('Testeur');
    await tester.page.getByTestId('quiz-rehearsal-submit').click();
    await expect(tester.page.getByTestId('quiz-waiting')).toBeVisible();

    // L'essai se lance sans confirmation.
    await screen.getByTestId('quiz-open-next').click();
    await expect(screen.getByTestId('quiz-host-prompt')).toContainText(
        'Bath-Schéba',
    );
    await expect(tester.page.getByTestId('quiz-prompt')).toContainText(
        'Bath-Schéba',
    );
    await screen.close();

    await tester.context.close();

    // Avec des cartes : la page des cartes et l'entree simulee.
    await owner.reload();
    await owner.getByTestId('quiz-rehearsal-cards').fill('2');
    await owner.getByTestId('quiz-rehearsal-prepare').click();
    await owner.getByTestId('quiz-rehearsal-confirm').click();
    await owner.getByTestId('quiz-rehearsal-cards-link').click();
    await expect(owner.getByTestId('quiz-rehearsal-ticket')).toHaveCount(2);
    await owner.getByTestId('quiz-rehearsal-enter').first().click();
    await expect(owner.getByTestId('quiz-rehearsal-enter')).toHaveCount(1);

    // Le billet recu par WhatsApp : le lien est lu dans le message lui-meme, puis « Jouer ».
    const share = await owner
        .getByTestId('quiz-rehearsal-whatsapp')
        .first()
        .getAttribute('href');
    const message = new URL(share ?? '').searchParams.get('text') ?? '';
    const invited = await phone(browser, 'Invite WhatsApp', '10.88.1.20');
    await invited.page.goto(message.slice(message.indexOf('http')));
    await expect(invited.page.getByTestId('quiz-trial-ticket')).toBeVisible();
    await expect(invited.page.getByTestId('ticket-quiz-how')).toBeVisible();
    await invited.page.getByTestId('ticket-play-quiz').click();
    await invited.page.getByTestId('quiz-join-linked').click();
    await expect(invited.page.getByTestId('quiz-waiting')).toBeVisible();
    await invited.context.close();

    await owner.goto(quizPath());
    await owner.getByTestId('quiz-rehearsal-erase').click();
    await owner.getByTestId('quiz-rehearsal-confirm').click();
    await expect(owner.getByTestId('quiz-rehearsal-erase')).toHaveCount(0);
});

test("l'invite rejoint depuis son billet et depuis la page de son dossier", async ({
    browser,
}) => {
    const { quizTickets } = state();

    awa = await phone(browser, quizTickets.awa.name, '10.88.0.10');
    await awa.page.goto(quizTickets.awa.url);
    await expect(awa.page.getByTestId('ticket-quiz-how')).toContainText(
        'Comment jouer',
    );
    await awa.page.getByTestId('ticket-play-quiz').click();
    await awa.page.getByTestId('quiz-join-linked').click();

    // L'invite principal passe par son dossier : le bouton y manquait (corrige le 2026-12-08).
    koffi = await phone(browser, quizTickets.koffi.name, '10.88.0.11');
    await koffi.page.goto(quizTickets.koffi.dossierUrl);
    await koffi.page.getByTestId('ticket-play-quiz').click();
    await koffi.page.getByTestId('quiz-join-linked').click();

    for (const guest of [awa, koffi]) {
        await expect(guest.page.getByTestId('quiz-playing-as')).toContainText(
            guest.name,
        );
        await expect(guest.page.getByTestId('quiz-waiting')).toBeVisible();
    }
});

test('un billet pas encore entre et un billet deja pris sont refuses', async ({
    browser,
}) => {
    const { quizTickets } = state();

    const mariam = await phone(browser, quizTickets.mariam.name, '10.88.0.12');
    await mariam.page.goto(quizTickets.mariam.url);
    await mariam.page.getByTestId('ticket-play-quiz').click();
    await mariam.page.getByTestId('quiz-join-linked').click();
    await expect(mariam.page.getByTestId('quiz-refusal')).toContainText(
        "l'entrée",
    );

    const intruder = await phone(browser, 'Intrus', '10.88.0.13');
    await intruder.page.goto(quizTickets.awa.url);
    await intruder.page.getByTestId('ticket-play-quiz').click();
    await intruder.page.getByTestId('quiz-join-linked').click();
    await expect(intruder.page.getByTestId('quiz-refusal')).toContainText(
        'autre téléphone',
    );

    await mariam.context.close();
    await intruder.context.close();
});

test("l'ecran d'animation : mode jeu, QR agrandi, raccourcis et garde-fous", async () => {
    const { tenantSlug } = state();

    await owner.goto(`/${tenantSlug}/game-mode`);
    await expect(owner.getByTestId('quiz-mode-game')).toHaveCount(1);

    host = await ownerContext.newPage();
    await host.goto(quizPath('/host'));
    await expect(host.getByTestId('quiz-host-waiting')).toBeVisible();
    await expect(host.getByTestId('quiz-host-joined')).toContainText(
        '2 joueurs ont rejoint',
    );

    // Q ouvre et referme le QR en grand.
    await host.keyboard.press('q');
    await expect(host.getByTestId('quiz-qr-dialog')).toBeVisible();
    await host.keyboard.press('q');
    await expect(host.getByTestId('quiz-qr-dialog')).toHaveCount(0);

    // Une combinaison appartient au navigateur ; la touche seule agit.
    await host.keyboard.press('Control+h');
    await expect(host.getByTestId('quiz-host-controls')).toBeVisible();
    await host.keyboard.press('h');
    await expect(host.getByTestId('quiz-host-controls')).toHaveCount(0);
    await host.keyboard.press('h');
    await expect(host.getByTestId('quiz-host-controls')).toBeVisible();

    // La barre d'espace ne lance pas le vrai jeu sans confirmation, et renoncer ne lance rien.
    await host.locator('body').click({ position: { x: 5, y: 5 } });
    await host.keyboard.press('Space');
    await expect(host.getByTestId('quiz-start-confirm')).toBeVisible();
    await expect(host.getByRole('dialog')).toContainText('10 questions');
    await host.getByRole('button', { name: 'Annuler' }).click();
    await expect(host.getByTestId('quiz-host-waiting')).toBeVisible();

    // Terminer est range dans un menu, et se confirme.
    await expect(host.getByTestId('quiz-end')).toHaveCount(0);
    await host.getByTestId('quiz-more').click();
    await host.getByTestId('quiz-end').click();
    await expect(host.getByRole('dialog')).toContainText('10');
    await host.getByRole('button', { name: 'Annuler' }).click();
    await expect(host.getByTestId('quiz-host-waiting')).toBeVisible();
});

test('question 1, une seule bonne reponse : le gagnant est designe sans tirage', async () => {
    await host.getByTestId('quiz-open-next').click();
    await host.getByTestId('quiz-start-confirm').click();
    await expect(host.getByTestId('quiz-host-prompt')).toContainText(
        'Bath-Schéba',
    );
    await expect(host.getByTestId('quiz-enlarge-qr')).toHaveCount(0);

    await expect(awa.page.getByTestId('quiz-prompt')).toContainText(
        'Bath-Schéba',
    );
    await answer(awa, ['C']);
    await answer(koffi, ['A']);
    await expect(host.getByTestId('quiz-host-count')).toContainText(
        '2 réponses',
    );

    // La question reste sous les yeux de l'invite, son choix coche, sans la bonne reponse.
    await expect(awa.page.getByTestId('quiz-recap-option-C')).toHaveAttribute(
        'data-chosen',
        'true',
    );
    await expect(
        awa.page.getByTestId('quiz-recap').locator('[data-correct]'),
    ).toHaveCount(0);

    await closeAndReveal();
    await expect(host.getByTestId('quiz-host-option-C')).toHaveAttribute(
        'data-correct',
        'true',
    );
    await expect(awa.page.getByTestId('quiz-correct')).toBeVisible();
    await expect(koffi.page.getByTestId('quiz-wrong')).toBeVisible();
    await expect(koffi.page.getByTestId('quiz-recap-option-C')).toHaveAttribute(
        'data-correct',
        'true',
    );

    await expect(host.getByTestId('quiz-draw')).toContainText(
        'Afficher le gagnant',
    );
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toContainText(awa.name);
    await expect(host.getByTestId('quiz-drawing')).toHaveCount(0);
    await expect(awa.page.getByTestId('quiz-won')).toBeVisible();
    await expect(koffi.page.getByTestId('quiz-wrong')).toBeVisible();
});

test('question 2, deux bonnes reponses : le tirage au sort designe un des deux', async () => {
    await openQuestion('Judas');
    await answer(awa, ['B']);
    await answer(koffi, ['B']);
    await closeAndReveal();

    await expect(host.getByTestId('quiz-draw')).toContainText('Tirer au sort');
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toBeVisible({
        timeout: 10_000,
    });

    const winnerName = await host.getByTestId('quiz-winner').innerText();
    const [winner, other] = winnerName.includes(awa.name)
        ? [awa, koffi]
        : [koffi, awa];
    await expect(winner.page.getByTestId('quiz-won')).toBeVisible();
    await expect(other.page.getByTestId('quiz-correct')).toBeVisible();
});

test('question 3, personne ne trouve : Continuer, sans tirage ni gagnant', async () => {
    await openQuestion('sagesse');
    await answer(awa, ['A']);
    await answer(koffi, ['C']);
    await closeAndReveal();

    await expect(host.getByTestId('quiz-draw')).toContainText('Continuer');
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-no-winner')).toBeVisible();
    await expect(host.getByTestId('quiz-drawing')).toHaveCount(0);
    await expect(awa.page.getByTestId('quiz-wrong')).toBeVisible();
});

test('question 4, ecran et telephone recharges reprennent la question ; sans reponse, le telephone le dit', async () => {
    await openQuestion('Lydie');

    await host.reload();
    await expect(host.getByTestId('quiz-host-prompt')).toContainText('Lydie');
    await koffi.page.reload();
    await expect(koffi.page.getByTestId('quiz-prompt')).toContainText('Lydie');

    await answer(awa, ['B']);
    await awa.page.reload();
    await expect(awa.page.getByTestId('quiz-answered')).toBeVisible();
    await expect(awa.page.getByTestId('quiz-recap-option-B')).toHaveAttribute(
        'data-chosen',
        'true',
    );

    await closeAndReveal();
    await expect(koffi.page.getByTestId('quiz-not-answered')).toBeVisible();
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toContainText(awa.name);
});

test('choix multiple : tout ou rien', async () => {
    test.setTimeout(150_000);
    // Les questions 5 et 6, sans reponse, pour arriver au choix multiple.
    for (const text of ['Belschatsar', 'Jean-Baptiste']) {
        await openQuestion(text);
        await closeAndReveal();
        await host.getByTestId('quiz-draw').click();
        await expect(host.getByTestId('quiz-no-winner')).toBeVisible();
    }

    await openQuestion('fruit de');
    await expect(awa.page.getByTestId('quiz-multiple-hint')).toBeVisible();
    await answer(awa, ['B', 'C', 'D']);
    // Une bonne proposition oubliee : la reponse est fausse.
    await answer(koffi, ['B', 'C']);
    await closeAndReveal();

    await expect(awa.page.getByTestId('quiz-correct')).toBeVisible();
    await expect(koffi.page.getByTestId('quiz-wrong')).toBeVisible();
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toContainText(awa.name);
});

test('vrai ou faux', async () => {
    await openQuestion('Priscille');
    await answer(koffi, ['Vrai']);
    await answer(awa, ['Faux']);
    await closeAndReveal();

    await expect(koffi.page.getByTestId('quiz-correct')).toBeVisible();
    await expect(awa.page.getByTestId('quiz-wrong')).toBeVisible();
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toContainText(koffi.name);
});

test('comportements dans la salle : retardataire, onglet ferme, changement d avis, double toucher, temps ecoule', async ({
    browser,
}) => {
    test.setTimeout(150_000);
    const { tenantSlug, quizEventId, quizTickets } = state();

    // Le retardataire refuse tout a l'heure passe par l'accueil, qui le fait entrer.
    await owner.goto(`/${tenantSlug}/events/${quizEventId}/scan`);
    // Comme un agent a sa premiere visite : choisir le code qui deverrouille l'ecran de scan.
    const pin = owner.getByTestId('scan-pin-form');
    await pin.waitFor({ timeout: 10_000 }).catch(() => undefined);

    if (await pin.isVisible()) {
        for (const field of await pin.locator('input').all()) {
            await field.fill('4829');
        }

        await owner.getByTestId('scan-pin-submit').click();
        await expect(pin).toHaveCount(0);
    }

    await owner
        .getByTestId('guest-lookup-search')
        .fill(quizTickets.mariam.name);
    await owner.getByTestId('guest-lookup-submit').click();
    await owner
        .getByTestId('guest-lookup-row')
        .getByTestId('guest-lookup-admit')
        .click();
    await owner.getByTestId('guest-lookup-confirm').click();

    // Il rejoint entre deux questions.
    const mariam = await phone(browser, quizTickets.mariam.name, '10.88.0.20');
    await mariam.page.goto(quizTickets.mariam.url);
    await mariam.page.getByTestId('ticket-play-quiz').click();
    await mariam.page.getByTestId('quiz-join-linked').click();
    await expect(mariam.page.getByTestId('quiz-playing-as')).toContainText(
        mariam.name,
    );

    // Onglet ferme puis rouvert depuis le billet : toujours le meme joueur, rien a refaire.
    await awa.page.close();
    awa.page = await awa.context.newPage();
    await awa.page.goto(quizTickets.awa.url);
    await awa.page.getByTestId('ticket-play-quiz').click();
    await expect(awa.page.getByTestId('quiz-playing-as')).toContainText(
        awa.name,
    );

    await openQuestion('Moïse');
    await expect(mariam.page.getByTestId('quiz-prompt')).toContainText('Moïse');

    // Changer d'avis avant de valider : seul le dernier choix part.
    await awa.page.getByTestId('quiz-option-Vrai').click();
    await awa.page.getByTestId('quiz-option-Faux').click();
    await awa.page.getByTestId('quiz-submit').dblclick();
    await expect(awa.page.getByTestId('quiz-answered')).toBeVisible();
    await expect(
        awa.page.getByTestId('quiz-recap-option-Faux'),
    ).toHaveAttribute('data-chosen', 'true');
    await expect(
        awa.page.getByTestId('quiz-recap-option-Vrai'),
    ).not.toHaveAttribute('data-chosen', 'true');

    await answer(mariam, ['Vrai']);
    await expect(host.getByTestId('quiz-host-count')).toContainText(
        '2 réponses',
    );

    await closeAndReveal();
    await expect(koffi.page.getByTestId('quiz-not-answered')).toBeVisible();
    await expect(mariam.page.getByTestId('quiz-wrong')).toBeVisible();
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toContainText(awa.name);

    // Le QR en grand reste disponible entre deux questions.
    await host.getByTestId('quiz-enlarge-qr').click();
    await expect(host.getByTestId('quiz-qr-dialog')).toBeVisible();
    await host.keyboard.press('Escape');
    await expect(host.getByTestId('quiz-qr-dialog')).toHaveCount(0);
});

test('derniere question : choisir sans valider jusqu a la fin du temps n envoie rien', async () => {
    test.setTimeout(120_000);

    await openQuestion('ombre');
    await answer(awa, ['D']);
    await koffi.page.getByTestId('quiz-option-D').click();

    await expect(koffi.page.getByTestId('quiz-closed')).toBeVisible({
        timeout: 40_000,
    });
    await expect(koffi.page.getByTestId('quiz-submit')).toHaveCount(0);

    await expect(host.getByTestId('quiz-reveal')).toBeEnabled();
    await host.getByTestId('quiz-reveal').click();
    await expect(koffi.page.getByTestId('quiz-not-answered')).toBeVisible({
        timeout: 20_000,
    });
    await host.getByTestId('quiz-draw').click();
    await expect(host.getByTestId('quiz-winner')).toContainText(awa.name, {
        timeout: 20_000,
    });
});

test("un telephone en panne : l'equipe libere le billet, qui rejoint depuis un autre", async ({
    browser,
}) => {
    const { quizTickets } = state();

    await owner.goto(quizPath('/winners'));
    await owner.getByTestId('quiz-winners-tab-players').click();
    await owner
        .getByTestId('quiz-player-row')
        .filter({ hasText: koffi.name })
        .getByTestId('quiz-release')
        .click();
    await owner.getByTestId('quiz-release-confirm').click();
    await expect(
        owner.getByTestId('quiz-player-row').filter({ hasText: koffi.name }),
    ).toContainText('Libéré');

    await koffi.page.reload();
    await expect(koffi.page.getByTestId('quiz-join')).toBeVisible();

    const second = await phone(browser, koffi.name, '10.88.0.14');
    await second.page.goto(quizTickets.koffi.dossierUrl);
    await second.page.getByTestId('ticket-play-quiz').click();
    await second.page.getByTestId('quiz-join-linked').click();
    await expect(second.page.getByTestId('quiz-playing-as')).toContainText(
        koffi.name,
    );
    koffi = second;
});

test('terminer le jeu : ecran, telephones, billets et mode jeu le prennent en compte', async () => {
    const { tenantSlug, quizTickets } = state();

    await host.reload();
    await expect(host.getByTestId('quiz-more')).toHaveCount(0);
    // Jeu fini : l'ecran invite a terminer, et sortir sans le faire est retenu.
    await expect(host.getByTestId('quiz-host-finish')).toBeVisible();
    await host.getByTestId('quiz-winners-link').click();
    await expect(host.getByTestId('quiz-leave-confirm')).toBeVisible();
    await host.getByRole('button', { name: 'Rester' }).click();
    await host.getByTestId('quiz-end').click();
    await expect(host.getByRole('dialog')).toBeVisible();
    await host.getByTestId('quiz-end-confirm').click();

    await expect(host.getByTestId('quiz-host-ended')).toBeVisible();
    for (const guest of [awa, koffi]) {
        await expect(guest.page.getByTestId('quiz-ended')).toBeVisible();
    }

    // Le billet mene desormais aux resultats : gains et reponses.
    await awa.page.goto(quizTickets.awa.url);
    await expect(awa.page.getByTestId('ticket-play-quiz')).toHaveCount(0);
    await awa.page.getByTestId('ticket-quiz-results').click();
    await expect(awa.page.getByTestId('quiz-history')).toContainText(
        'Vous avez gagné',
    );
    await koffi.page.goto(quizTickets.koffi.dossierUrl);
    await expect(koffi.page.getByTestId('ticket-play-quiz')).toHaveCount(0);
    await koffi.page.getByTestId('ticket-quiz-results').click();
    await expect(koffi.page.getByTestId('quiz-history')).toContainText(
        'Mes réponses',
    );

    await owner.goto(`/${tenantSlug}/game-mode`);
    await expect(owner.getByTestId('quiz-mode-empty')).toBeVisible();
});

test("la liste des gagnants nomme l'invite, le lot se remet", async () => {
    await owner.goto(quizPath('/winners'));
    // Dix questions jouees, dix designations.
    await expect(owner.getByTestId('quiz-draw-row')).toHaveCount(10);

    const row = owner
        .getByTestId('quiz-draw-row')
        .filter({ hasText: awa.name })
        .first();
    await row.getByTestId('quiz-hand-out').click();
    await owner.getByTestId('quiz-hand-out-confirm').click();
    await expect(row).toContainText('Remis');
});
