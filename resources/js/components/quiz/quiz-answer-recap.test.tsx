import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { QuizLiveQuestion } from '@/types';
import { QuizAnswerRecap } from './quiz-answer-recap';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

const question: QuizLiveQuestion = {
    id: 1,
    prompt: 'Qui a oint David ?',
    type: 'single',
    options: [
        { id: 11, label: 'A', text: 'Samuel' },
        { id: 12, label: 'B', text: 'Elie' },
        { id: 13, label: 'C', text: 'Nathan' },
    ],
    closesAt: null,
    durationSeconds: 20,
    roundName: 'Manche',
    roundPosition: 1,
    position: 2,
    total: 10,
};

const option = (text: string) =>
    screen.getByText(text).closest('[data-test^="quiz-recap-option"]');

describe('QuizAnswerRecap', () => {
    it('rappelle la question et toutes les propositions, le choix de l invite coche', () => {
        render(
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={[12]}
                correctOptionIds={null}
            />,
        );

        expect(screen.getByText('Qui a oint David ?')).toBeTruthy();
        expect(option('Elie')?.getAttribute('data-chosen')).toBe('true');
        expect(option('Samuel')?.getAttribute('data-chosen')).toBeNull();
        expect(
            within(option('Elie') as HTMLElement).getByText(
                'quiz.guest.your_choice',
            ),
        ).toBeTruthy();
    });

    it('ne marque aucune bonne reponse avant la revelation', () => {
        render(
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={[12]}
                correctOptionIds={null}
            />,
        );

        expect(screen.queryByText('quiz.guest.correct_option')).toBeNull();
    });

    it('marque la bonne reponse une fois revelee', () => {
        render(
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={[12]}
                correctOptionIds={[11]}
            />,
        );

        expect(option('Samuel')?.getAttribute('data-correct')).toBe('true');
        expect(option('Elie')?.getAttribute('data-correct')).toBeNull();
        expect(
            within(option('Samuel') as HTMLElement).getByText(
                'quiz.guest.correct_option',
            ),
        ).toBeTruthy();
    });

    it('sans reponse donnee, rien n est coche', () => {
        render(
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={null}
                correctOptionIds={null}
            />,
        );

        expect(screen.queryByText('quiz.guest.your_choice')).toBeNull();
    });

    it('distingue un choix faux, une fois la reponse revelee seulement', () => {
        const { rerender } = render(
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={[12]}
                correctOptionIds={null}
            />,
        );

        expect(option('Elie')?.getAttribute('data-wrong')).toBeNull();

        rerender(
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={[12]}
                correctOptionIds={[11]}
            />,
        );

        expect(option('Elie')?.getAttribute('data-wrong')).toBe('true');
        expect(option('Samuel')?.getAttribute('data-wrong')).toBeNull();
    });
});
