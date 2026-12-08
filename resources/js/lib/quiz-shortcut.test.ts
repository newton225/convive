import { describe, expect, it } from 'vite-plus/test';
import { isHostShortcut } from './quiz-shortcut';

const key = (overrides: Partial<KeyboardEvent>) => ({
    ctrlKey: false,
    metaKey: false,
    altKey: false,
    repeat: false,
    ...overrides,
});

describe('isHostShortcut', () => {
    it('accepte une touche seule', () => {
        expect(isHostShortcut(key({}))).toBe(true);
    });

    it('laisse au navigateur toute combinaison et ignore une touche maintenue', () => {
        expect(isHostShortcut(key({ ctrlKey: true }))).toBe(false);
        expect(isHostShortcut(key({ metaKey: true }))).toBe(false);
        expect(isHostShortcut(key({ altKey: true }))).toBe(false);
        expect(isHostShortcut(key({ repeat: true }))).toBe(false);
    });
});
