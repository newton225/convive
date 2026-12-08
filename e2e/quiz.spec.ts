import fs from 'node:fs';
import path from 'node:path';
import { devices } from '@playwright/test';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import { root } from './environment';
import { expect, test } from './support/fixtures';
import { signIn, state } from './support/helpers';

/**
 * Le jeu de questions de bout en bout (decision du 2026-12-06) : l'organisateur importe la premiere
 * serie par collage et ouvre l'ecran projete ; deux invites entres rejoignent depuis le lien de leur
 * billet, chacun sur son telephone ; l'un repond juste, l'autre faux ; la reponse s'affiche, le
 * tirage designe celui qui a trouve. Le direct passe par Reverb, lance avec les tests.
 */
test.describe.configure({ mode: 'serial' });

let ownerContext: BrowserContext;
let owner: Page;
let host: Page;
const guests: { context: BrowserContext; page: Page; name: string }[] = [];

// La premiere serie seulement : dix questions, la premiere a choix unique (bonne reponse C).
const seriesOne = fs
    .readFileSync(
        path.join(root, 'tests', 'Fixtures', 'quiz', 'series.txt'),
        'utf8',
    )
    .split('Les profondeurs des Écritures')[0];

async function guestPage(browser: Browser, name: string, address: string) {
    const context = await browser.newContext({
        ...devices['iPhone 14'],
        locale: 'fr-FR',
        extraHTTPHeaders: { 'X-Forwarded-For': address },
    });

    return { context, page: await context.newPage(), name };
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
    await Promise.all(guests.map((guest) => guest.context.close()));
    await ownerContext.close();
});

test("l'organisateur importe la premiere serie par collage", async () => {
    const { tenantSlug, quizEventId } = state();

    await owner.goto(`/${tenantSlug}/events/${quizEventId}/quiz`);
    await owner.getByTestId('quiz-import-open').click();
    await owner.getByTestId('quiz-import-text').fill(seriesOne);
    await owner.getByTestId('quiz-import-preview-submit').click();

    await expect(owner.getByTestId('quiz-import-row')).toHaveCount(10);
    await owner.getByTestId('quiz-import-confirm').click();

    await expect(owner.getByText('10 questions ajoutées.')).toBeVisible();
});

test('deux invites entres rejoignent le jeu depuis leur billet', async ({
    browser,
}) => {
    const { tenantSlug, quizEventId, quizTickets } = state();

    host = await ownerContext.newPage();
    await host.goto(`/${tenantSlug}/events/${quizEventId}/quiz/host`);
    await expect(host.getByTestId('quiz-host-waiting')).toBeVisible();

    for (const [index, ticket] of quizTickets.entries()) {
        const guest = await guestPage(
            browser,
            ticket.name,
            `10.88.0.${index + 10}`,
        );
        guests.push(guest);

        await guest.page.goto(ticket.url);
        await guest.page.getByTestId('ticket-play-quiz').click();
        await guest.page.getByTestId('quiz-join-linked').click();

        await expect(guest.page.getByTestId('quiz-playing-as')).toContainText(
            ticket.name,
        );
        await expect(guest.page.getByTestId('quiz-waiting')).toBeVisible();
    }
});

test("la question s'affiche partout, un invite repond juste et l'autre faux", async () => {
    await host.getByTestId('quiz-open-next').click();
    await host.getByTestId('quiz-start-confirm').click();
    await expect(host.getByTestId('quiz-host-prompt')).toContainText(
        'Bath-Schéba',
    );

    const [right, wrong] = guests;

    await expect(right.page.getByTestId('quiz-prompt')).toContainText(
        'Bath-Schéba',
    );
    await right.page.getByTestId('quiz-option-C').click();
    await right.page.getByTestId('quiz-submit').click();
    await expect(right.page.getByTestId('quiz-answered')).toBeVisible();

    await expect(wrong.page.getByTestId('quiz-prompt')).toContainText(
        'Bath-Schéba',
    );
    await wrong.page.getByTestId('quiz-option-A').click();
    await wrong.page.getByTestId('quiz-submit').click();
    await expect(wrong.page.getByTestId('quiz-answered')).toBeVisible();

    await expect(host.getByTestId('quiz-host-count')).toContainText(
        '2 réponses',
    );
});

test('la reponse puis le tirage designent celui qui a trouve', async () => {
    const [right, wrong] = guests;

    await host.getByTestId('quiz-close').click();
    // La cloture est arrondie a la seconde superieure, puis viennent les deux secondes de tolerance : on
    // compte a partir de la cloture enregistree, pas du clic.
    await expect(host.getByTestId('quiz-close')).toHaveCount(0);
    await host.waitForTimeout(3_500);
    await host.getByTestId('quiz-reveal').click();

    await expect(host.getByTestId('quiz-host-option-C')).toHaveAttribute(
        'data-correct',
        'true',
    );
    await expect(right.page.getByTestId('quiz-correct')).toBeVisible();
    await expect(wrong.page.getByTestId('quiz-wrong')).toBeVisible();

    await host.getByTestId('quiz-draw').click();

    await expect(host.getByTestId('quiz-winner')).toContainText(right.name, {
        timeout: 10_000,
    });
    await expect(right.page.getByTestId('quiz-won')).toBeVisible();
    await expect(wrong.page.getByTestId('quiz-wrong')).toBeVisible();
});

test("la liste des gagnants nomme l'invite, le lot se remet", async () => {
    const { tenantSlug, quizEventId } = state();
    const [right] = guests;

    await owner.goto(`/${tenantSlug}/events/${quizEventId}/quiz/winners`);
    const row = owner.getByTestId('quiz-draw-row').first();

    await expect(row).toContainText(right.name);
    await row.getByTestId('quiz-hand-out').click();
    await owner.getByTestId('quiz-hand-out-confirm').click();
    await expect(row).toContainText('Remis');
});
