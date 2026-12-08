import { useState } from 'react';

type Preferences = {
    // Une seule manche ouverte a la fois.
    single: boolean;
    // A l'ouverture de la page : tout deploye (par defaut) ou tout reduit.
    startOpen: boolean;
};

const StorageKey = 'convive.quiz.rounds';

const Defaults: Preferences = { single: false, startOpen: true };

function storedPreferences(): Preferences {
    try {
        const stored: unknown = JSON.parse(
            window.localStorage.getItem(StorageKey) ?? 'null',
        );

        if (typeof stored !== 'object' || stored === null) {
            return Defaults;
        }

        return {
            single: 'single' in stored && stored.single === true,
            startOpen: !('startOpen' in stored && stored.startOpen === false),
        };
    } catch {
        return Defaults;
    }
}

export type QuizRoundsDisplay = ReturnType<typeof useQuizRoundsDisplay>;

/**
 * Quelles manches sont deployees sur la page de preparation (decision du 2026-12-08), avec les
 * preferences gardees sur ce navigateur.
 */
export function useQuizRoundsDisplay(roundIds: number[]) {
    const [preferences, setPreferences] = useState(storedPreferences);
    // Les manches touchees depuis l'arrivee sur la page ; les autres suivent la preference.
    const [touched, setTouched] = useState<Record<number, boolean>>({});

    const save = (next: Preferences) => {
        setPreferences(next);

        try {
            window.localStorage.setItem(StorageKey, JSON.stringify(next));
        } catch {
            // Stockage refuse par le navigateur : le choix vaut pour cette visite.
        }
    };

    const isOpen = (id: number) =>
        touched[id] ?? (!preferences.single && preferences.startOpen);

    const all = (open: boolean) =>
        setTouched(Object.fromEntries(roundIds.map((id) => [id, open])));

    const only = (openId: number | undefined) =>
        setTouched(
            Object.fromEntries(roundIds.map((id) => [id, id === openId])),
        );

    return {
        single: preferences.single,
        startOpen: preferences.startOpen,
        isOpen,
        toggle: (id: number, open: boolean) => {
            if (preferences.single && open) {
                only(id);

                return;
            }

            setTouched((current) => ({ ...current, [id]: open }));
        },
        expandAll: () => {
            // Tout deployer contredit « une seule a la fois » : le reglage s'efface.
            if (preferences.single) {
                save({ ...preferences, single: false });
            }

            all(true);
        },
        collapseAll: () => all(false),
        setSingle: (single: boolean) => {
            save({ ...preferences, single });

            if (single) {
                only(roundIds.find(isOpen));
            }
        },
        setStartOpen: (startOpen: boolean) =>
            save({ ...preferences, startOpen }),
    };
}
