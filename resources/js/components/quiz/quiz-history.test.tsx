import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { QuizHistory as History } from '@/types';
import { QuizHistory } from './quiz-history';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({
        t: (key: string, params?: { answer?: string }) => params?.answer ?? key,
        locale: 'fr',
    }),
}));

const history = (wins: number[]): History => ({
    wins,
    questions: [
        {
            question: {
                id: 1,
                prompt: 'Qui a oint David ?',
                type: 'single',
                options: [
                    { id: 11, label: 'A', text: 'Samuel' },
                    { id: 12, label: 'B', text: 'Elie' },
                ],
                closesAt: null,
                durationSeconds: 20,
                roundName: 'Manche',
                roundPosition: 1,
                position: 1,
                total: 10,
            },
            chosenOptionIds: [12],
            correctOptionIds: [11],
            answered: true,
            correct: false,
            won: false,
        },
    ],
});

describe('QuizHistory', () => {
    it('annonce les gains et quoi faire', () => {
        render(<QuizHistory history={history([3, 5])} rehearsal={false} />);

        expect(screen.getByText('quiz.guest.history.won')).toBeTruthy();
        expect(screen.getByText('quiz.guest.won_body')).toBeTruthy();
    });

    it('rappelle chaque question avec la bonne reponse', () => {
        render(<QuizHistory history={history([])} rehearsal={false} />);

        expect(screen.getByText('quiz.guest.history.no_win')).toBeTruthy();
        expect(screen.getByText('Qui a oint David ?')).toBeTruthy();
        expect(screen.getByText('quiz.guest.correct_option')).toBeTruthy();
    });

    it('rappelle la bonne reponse sous une reponse fausse', () => {
        render(<QuizHistory history={history([])} rehearsal={false} />);

        expect(
            document.querySelector('[data-test="quiz-history-answer"]')
                ?.textContent,
        ).toContain('A. Samuel');
    });
});
