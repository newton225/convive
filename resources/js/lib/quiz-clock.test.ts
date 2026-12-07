import { describe, expect, it } from 'vite-plus/test';
import { remainingMs } from './quiz-clock';

const closesAt = '2026-12-12T20:00:20.000Z';
const serverNow = '2026-12-12T20:00:00.000Z';

describe('remainingMs', () => {
    it('compte le temps restant quand les horloges sont alignees', () => {
        const received = Date.parse(serverNow);

        expect(
            remainingMs(closesAt, serverNow, received, received + 5_000),
        ).toBe(15_000);
    });

    it('retire un telephone en avance de trente secondes', () => {
        const received = Date.parse(serverNow) + 30_000;

        expect(
            remainingMs(closesAt, serverNow, received, received + 5_000),
        ).toBe(15_000);
    });

    it('retire un telephone en retard de deux minutes', () => {
        const received = Date.parse(serverNow) - 120_000;

        expect(
            remainingMs(closesAt, serverNow, received, received + 5_000),
        ).toBe(15_000);
    });

    it('ne rend jamais un temps negatif', () => {
        const received = Date.parse(serverNow);

        expect(
            remainingMs(closesAt, serverNow, received, received + 60_000),
        ).toBe(0);
    });
});
