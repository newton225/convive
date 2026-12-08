import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import { QuizPlayButton } from './quiz-play-button';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

describe('QuizPlayButton', () => {
    it('explique comment jouer, entree comprise quand le jeu l exige', () => {
        render(<QuizPlayButton url="/jeu" requiresArrival />);

        expect(screen.getByText('quiz.guest.how_arrival')).toBeTruthy();
        expect(screen.getByText('quiz.guest.how_open')).toBeTruthy();
        expect(screen.getByText('quiz.guest.how_answer')).toBeTruthy();
        expect(screen.getByText('quiz.guest.how_one_phone')).toBeTruthy();
    });

    it('ne parle pas de l entree quand le jeu ne l exige pas', () => {
        render(<QuizPlayButton url="/jeu" requiresArrival={false} />);

        expect(screen.queryByText('quiz.guest.how_arrival')).toBeNull();
    });
});
