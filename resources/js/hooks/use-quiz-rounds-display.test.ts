import { act, renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { useQuizRoundsDisplay } from './use-quiz-rounds-display';

const rounds = [1, 2, 3];
const render = () => renderHook(() => useQuizRoundsDisplay(rounds));
const openRounds = (display: ReturnType<typeof useQuizRoundsDisplay>) =>
    rounds.filter((id) => display.isOpen(id));

describe('useQuizRoundsDisplay', () => {
    beforeEach(() => window.localStorage.clear());

    it('deploie tout au depart', () => {
        expect(openRounds(render().result.current)).toEqual([1, 2, 3]);
    });

    it('reduit et deploie tout, ou une manche seule', () => {
        const { result } = render();

        act(() => result.current.collapseAll());
        expect(openRounds(result.current)).toEqual([]);

        act(() => result.current.toggle(2, true));
        expect(openRounds(result.current)).toEqual([2]);

        act(() => result.current.expandAll());
        expect(openRounds(result.current)).toEqual([1, 2, 3]);
    });

    it('n en garde qu une ouverte quand on le demande, jusqu a tout deployer', () => {
        const { result } = render();

        act(() => result.current.setSingle(true));
        expect(openRounds(result.current)).toEqual([1]);

        act(() => result.current.toggle(3, true));
        expect(openRounds(result.current)).toEqual([3]);

        act(() => result.current.expandAll());
        expect(result.current.single).toBe(false);
        expect(openRounds(result.current)).toEqual([1, 2, 3]);
    });

    it('retient les preferences d une visite a l autre', () => {
        const first = render();
        act(() => first.result.current.setStartOpen(false));
        first.unmount();

        const { result } = render();

        expect(result.current.startOpen).toBe(false);
        expect(openRounds(result.current)).toEqual([]);
    });
});
