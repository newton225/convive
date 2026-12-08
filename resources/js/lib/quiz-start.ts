import type { QuizPhaseValue } from '@/types';

/**
 * La premiere question du vrai jeu est le point de non-retour : elle est marquee jouee et
 * l'application ne revient pas en arriere. Elle seule se confirme (decision du 2026-12-08), ni les
 * suivantes ni la partie d'essai.
 */
export function needsStartConfirmation(
    gesture: string,
    phase: QuizPhaseValue,
    rehearsal: boolean,
): boolean {
    return gesture === 'openNext' && phase === 'idle' && !rehearsal;
}
