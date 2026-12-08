import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { QuizPhaseValue } from '@/types';
import { QuizHostControls } from './quiz-host-controls';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

const controls = (
    phase: QuizPhaseValue,
    correctCount: number | null,
    remaining = 2,
    revealWait = 0,
) =>
    render(
        <QuizHostControls
            phase={phase}
            remaining={remaining}
            correctCount={correctCount}
            processing={false}
            revealWait={revealWait}
            winnersUrl={null}
            gameModeUrl="/mode"
            canShowQr={phase !== 'open'}
            onShowQr={vi.fn()}
            onGesture={vi.fn()}
            onHide={vi.fn()}
        />,
    );

describe('QuizHostControls', () => {
    it.each([
        [0, 'quiz.host.continue'],
        [1, 'quiz.host.designate'],
        [3, 'quiz.host.draw'],
    ])('avec %i bonne(s) reponse(s), le bouton dit %s', (count, label) => {
        controls('revealed', count);

        expect(screen.getByRole('button', { name: label })).toBeTruthy();
    });

    it('propose d agrandir le QR code entre deux questions seulement', () => {
        controls('open', null);

        expect(
            screen.queryByRole('button', { name: 'quiz.host.enlarge_qr' }),
        ).toBeNull();
    });

    it('range « Terminer le jeu » dans le menu tant qu il reste des questions', () => {
        controls('idle', null);

        expect(
            screen.queryByRole('button', { name: 'quiz.host.end' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'quiz.host.more' }),
        ).toBeTruthy();
    });

    it('propose de terminer directement une fois les questions jouees', () => {
        controls('drawn', 1, 0);

        expect(
            screen.getByRole('button', { name: 'quiz.host.end' }),
        ).toBeTruthy();
    });

    it('fait attendre « Afficher la reponse » tant que des reponses sont acceptees', () => {
        controls('closed', null, 2, 3);

        expect(
            screen.getByRole('button', { name: 'quiz.host.reveal_in' }),
        ).toHaveProperty('disabled', true);
    });

    it('retient la sortie une fois toutes les questions jouees', () => {
        const onLeave = vi.fn();
        render(
            <QuizHostControls
                phase="drawn"
                remaining={0}
                correctCount={1}
                processing={false}
                revealWait={0}
                winnersUrl="/gagnants"
                gameModeUrl="/mode"
                canShowQr
                onShowQr={vi.fn()}
                onGesture={vi.fn()}
                onHide={vi.fn()}
                onLeave={onLeave}
            />,
        );

        fireEvent.click(screen.getByText('quiz.host.game_mode'));
        fireEvent.click(screen.getByText('quiz.editor.winners_link'));

        expect(onLeave.mock.calls).toEqual([['/mode'], ['/gagnants']]);
    });
});
