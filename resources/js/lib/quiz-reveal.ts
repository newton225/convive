// La tolerance du serveur (`Quiz::GraceSeconds`) : il refuse d'afficher la reponse tant qu'il en accepte.
const GraceMs = 2_000;

// Le serveur exige d'avoir depasse la limite, pas de l'atteindre : une petite marge evite un refus.
const MarginMs = 300;

/**
 * Combien de temps avant que « Afficher la reponse » ne soit accepte, mesure sur l'horloge du serveur
 * (decision du 2026-12-08) : sans cette attente affichee, un clic trop tot restait sans effet visible.
 */
export function revealWaitMs(
    closesAt: string,
    serverNow: string,
    receivedAt: number,
    now: number,
): number {
    const serverTime = now + (Date.parse(serverNow) - receivedAt);

    return Math.max(0, Date.parse(closesAt) + GraceMs + MarginMs - serverTime);
}
