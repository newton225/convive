import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import { QuizPodium } from './quiz-podium';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({
        t: (key: string, params?: { name?: string; count?: number }) =>
            params?.name ? `${key} ${params.name}` : key,
        locale: 'fr',
    }),
}));

describe('QuizPodium', () => {
    it('nomme la manche et montre les places dans l ordre', () => {
        render(
            <QuizPodium
                podium={{
                    roundName: 'Manche 1',
                    entries: [
                        { rank: 1, name: 'Aya', tableNumber: 4, points: 9 },
                        {
                            rank: 2,
                            name: 'Koffi',
                            tableNumber: null,
                            points: 8,
                        },
                    ],
                }}
            />,
        );

        expect(screen.getByText('quiz.podium.round Manche 1')).toBeTruthy();
        const names = screen
            .getAllByRole('listitem')
            .map((item) => item.textContent);
        expect(names[0]).toContain('Aya');
        expect(names[1]).toContain('Koffi');
    });

    it('nomme le classement general et dit quand personne n a marque', () => {
        render(<QuizPodium podium={{ roundName: null, entries: [] }} />);

        expect(screen.getByText('quiz.podium.general')).toBeTruthy();
        expect(screen.getByText('quiz.podium.empty')).toBeTruthy();
    });
});
