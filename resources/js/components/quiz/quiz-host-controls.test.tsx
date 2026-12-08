import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { QuizPhaseValue } from '@/types';
import { QuizHostControls } from './quiz-host-controls';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

const controls = (phase: QuizPhaseValue, correctCount: number | null) =>
    render(
        <QuizHostControls
            phase={phase}
            remaining={2}
            correctCount={correctCount}
            processing={false}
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
});
