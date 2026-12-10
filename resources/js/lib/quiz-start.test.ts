import { describe, expect, it } from 'vite-plus/test';
import { needsStartConfirmation } from './quiz-start';

describe('needsStartConfirmation', () => {
    it('confirme la premiere question du vrai jeu', () => {
        expect(needsStartConfirmation('openNext', 'idle', false)).toBe(true);
    });

    it('ne ralentit ni les questions suivantes ni la partie d essai', () => {
        expect(needsStartConfirmation('openNext', 'podium', false)).toBe(false);
        expect(needsStartConfirmation('openNext', 'idle', true)).toBe(false);
        expect(needsStartConfirmation('reveal', 'closed', false)).toBe(false);
    });
});
