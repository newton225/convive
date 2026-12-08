import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import { QuizDrawReel } from './quiz-draw-reel';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

describe('QuizDrawReel', () => {
    it('dit aussitot que personne n a trouve, sans parler de tirage', () => {
        render(<QuizDrawReel winner={null} drawKey={1} eligibleCount={0} />);

        expect(screen.getByText('quiz.host.no_winner')).toBeTruthy();
        expect(screen.queryByText('quiz.host.drawing')).toBeNull();
    });

    it('fait patienter la salle quand plusieurs ont trouve', () => {
        render(
            <QuizDrawReel
                winner={{ name: 'Aya', tableNumber: null }}
                drawKey={1}
                eligibleCount={3}
            />,
        );

        expect(screen.getByText('quiz.host.drawing')).toBeTruthy();
        expect(screen.queryByText('Aya')).toBeNull();
    });
});
