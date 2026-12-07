import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { QuizLiveQuestion } from '@/types';
import { QuizOptionPicker } from './quiz-option-picker';

vi.mock('@/hooks/use-translation', () => ({
    useTranslation: () => ({ t: (key: string) => key, locale: 'fr' }),
}));

const question = (type: QuizLiveQuestion['type']): QuizLiveQuestion => ({
    id: 1,
    prompt: 'Question',
    type,
    options: [
        { id: 11, label: 'A', text: 'Samuel' },
        { id: 12, label: 'B', text: 'Elie' },
        { id: 13, label: 'C', text: 'Nathan' },
    ],
    closesAt: null,
    durationSeconds: 20,
    roundName: 'Manche',
    roundPosition: 1,
    position: 1,
    total: 10,
});

describe('QuizOptionPicker', () => {
    it('garde le bouton valider inactif sans selection', () => {
        render(
            <QuizOptionPicker
                question={question('single')}
                onSubmit={vi.fn()}
            />,
        );

        expect(
            screen.getByRole('button', { name: 'quiz.guest.submit' }),
        ).toHaveProperty('disabled', true);
    });

    it('remplace la selection sur un choix unique', () => {
        const onSubmit = vi.fn();
        render(
            <QuizOptionPicker
                question={question('single')}
                onSubmit={onSubmit}
            />,
        );

        fireEvent.click(screen.getByRole('radio', { name: /Samuel/ }));
        fireEvent.click(screen.getByRole('radio', { name: /Nathan/ }));
        fireEvent.click(
            screen.getByRole('button', { name: 'quiz.guest.submit' }),
        );

        expect(onSubmit).toHaveBeenCalledWith([13]);
    });

    it('cumule la selection sur un choix multiple', () => {
        const onSubmit = vi.fn();
        render(
            <QuizOptionPicker
                question={question('multiple')}
                onSubmit={onSubmit}
            />,
        );

        fireEvent.click(screen.getByRole('checkbox', { name: /Samuel/ }));
        fireEvent.click(screen.getByRole('checkbox', { name: /Nathan/ }));
        fireEvent.click(screen.getByRole('checkbox', { name: /Samuel/ }));
        fireEvent.click(screen.getByRole('checkbox', { name: /Elie/ }));
        fireEvent.click(
            screen.getByRole('button', { name: 'quiz.guest.submit' }),
        );

        expect(onSubmit).toHaveBeenCalledWith([13, 12]);
    });
});
