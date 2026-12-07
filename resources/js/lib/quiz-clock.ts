/**
 * Le temps restant d'une question, mesure sur l'horloge du serveur (spec, « Temps reel ») : le
 * decalage entre l'heure du serveur et celle du telephone est retire, pour que tous les ecrans
 * comptent la meme seconde. Jamais negatif.
 *
 * @param closesAt   fin de la question, heure du serveur
 * @param serverNow  heure du serveur quand l'etat a ete produit
 * @param receivedAt heure locale (ms) a laquelle l'etat est arrive
 * @param now        heure locale (ms) du calcul
 */
export function remainingMs(
    closesAt: string,
    serverNow: string,
    receivedAt: number,
    now: number,
): number {
    const offset = Date.parse(serverNow) - receivedAt;
    const serverTime = now + offset;

    return Math.max(0, Date.parse(closesAt) - serverTime);
}
