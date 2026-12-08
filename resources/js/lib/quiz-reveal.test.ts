import { describe, expect, it } from 'vite-plus/test';
import { revealWaitMs } from './quiz-reveal';

const serverNow = '2026-12-08T20:00:00.000Z';
const closesAt = '2026-12-08T20:00:10.000Z';
const wait = (elapsedMs: number) =>
    revealWaitMs(closesAt, serverNow, 1_000, 1_000 + elapsedMs);

describe('revealWaitMs', () => {
    it('attend la fin du temps puis la tolerance du serveur', () => {
        expect(wait(0)).toBe(12_300);
        expect(wait(10_000)).toBe(2_300);
        expect(wait(12_000)).toBe(300);
    });

    it('ne devient jamais negatif', () => {
        expect(wait(15_000)).toBe(0);
    });
});
