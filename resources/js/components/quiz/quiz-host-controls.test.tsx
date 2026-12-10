import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { QuizPhaseValue } from '@/types';
import { QuizHostControls } from './quiz-host-controls';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

type Options = {
    phase: QuizPhaseValue;
    nextStep: 'question' | 'podium' | 'ranking' | 'end' | null;
    remaining?: number;
    revealWait?: number;
    onLeave?: (url: string) => void;
};

const controls = ({
    phase,
    nextStep,
    remaining = 2,
    revealWait = 0,
    onLeave,
}: Options) =>
    render(
        <QuizHostControls
            phase={phase}
            nextStep={nextStep}
            remaining={remaining}
            processing={false}
            revealWait={revealWait}
            winnersUrl="/gagnants"
            gameModeUrl="/mode"
            canShowQr={phase !== 'open'}
            onShowQr={vi.fn()}
            onGesture={vi.fn()}
            onHide={vi.fn()}
            onLeave={onLeave}
        />,
    );

const button = (name: string) => screen.queryByRole('button', { name });

describe('QuizHostControls', () => {
    it.each([
        ['question', 'quiz.host.next'],
        ['podium', 'quiz.host.podium'],
        ['ranking', 'quiz.host.ranking'],
    ] as const)('quand il faut %s, le bouton dit %s', (nextStep, label) => {
        controls({ phase: 'revealed', nextStep });

        expect(button(label)).toBeTruthy();
    });

    it('propose d agrandir le QR code entre deux questions seulement', () => {
        controls({ phase: 'open', nextStep: null });

        expect(button('quiz.host.enlarge_qr')).toBeNull();
    });

    it('range « Terminer le jeu » dans le menu tant que le jeu n est pas fini', () => {
        controls({ phase: 'idle', nextStep: 'question' });

        expect(button('quiz.host.end')).toBeNull();
        expect(button('quiz.host.more')).toBeTruthy();
    });

    it('propose de terminer directement une fois le jeu fini', () => {
        controls({ phase: 'ranking', nextStep: 'end', remaining: 0 });

        expect(button('quiz.host.end')).toBeTruthy();
    });

    it('fait attendre « Afficher la reponse » tant que des reponses sont acceptees', () => {
        controls({ phase: 'closed', nextStep: null, revealWait: 3 });

        expect(button('quiz.host.reveal_in')).toHaveProperty('disabled', true);
    });

    it('retient la sortie quand le jeu est fini', () => {
        const onLeave = vi.fn();
        controls({ phase: 'ranking', nextStep: 'end', remaining: 0, onLeave });

        fireEvent.click(screen.getByText('quiz.host.game_mode'));
        fireEvent.click(screen.getByText('quiz.editor.winners_link'));

        expect(onLeave.mock.calls).toEqual([['/mode'], ['/gagnants']]);
    });
});
