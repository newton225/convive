import { useCallback, useMemo, useState } from 'react';
import type { QuizEditorRound } from '@/types';

export type QuizQuestionSelection = {
    // Les questions cochees encore modifiables : une question jouee ou supprimee depuis sort d'elle-meme.
    selectedIds: number[];
    isSelected: (id: number) => boolean;
    toggle: (ids: number[], checked: boolean) => void;
    clear: () => void;
};

/**
 * Les questions cochees de l'editeur, pour leur appliquer une meme duree. Une manche cochee coche ses
 * questions non jouees ; seules celles-ci se cochent.
 */
export function useQuizQuestionSelection(
    rounds: QuizEditorRound[],
): QuizQuestionSelection {
    const [ticked, setTicked] = useState<ReadonlySet<number>>(new Set());

    const selectable = useMemo(
        () =>
            new Set(
                rounds.flatMap((round) =>
                    round.questions
                        .filter((question) => !question.isPlayed)
                        .map((question) => question.id),
                ),
            ),
        [rounds],
    );

    const selectedIds = useMemo(
        () => [...ticked].filter((id) => selectable.has(id)),
        [ticked, selectable],
    );

    const isSelected = useCallback(
        (id: number) => ticked.has(id) && selectable.has(id),
        [ticked, selectable],
    );

    const toggle = useCallback((ids: number[], checked: boolean) => {
        setTicked((current) => {
            const next = new Set(current);
            ids.forEach((id) => (checked ? next.add(id) : next.delete(id)));

            return next;
        });
    }, []);

    const clear = useCallback(() => setTicked(new Set()), []);

    return { selectedIds, isSelected, toggle, clear };
}
