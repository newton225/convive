/**
 * Un raccourci de l'ecran d'animation est une touche seule, appuyee une fois : Ctrl, Alt ou Cmd
 * appartiennent au navigateur (recharger, nouvel onglet, historique), et une touche maintenue ne doit
 * pas enchainer les gestes.
 */
export function isHostShortcut(event: {
    ctrlKey?: boolean;
    metaKey?: boolean;
    altKey?: boolean;
    repeat?: boolean;
}): boolean {
    return !event.ctrlKey && !event.metaKey && !event.altKey && !event.repeat;
}
