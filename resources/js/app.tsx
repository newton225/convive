import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { documentCspNonce } from '@/lib/csp-nonce';
import { registerServiceWorker } from '@/lib/register-service-worker';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import ConsoleLayout from '@/layouts/console-layout';
import PageLayout from '@/layouts/page-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Convive';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name === 'showcase':
            // Les pages juridiques se lisent sans compte : meme piege, page blanche pour tout visiteur
            // anonyme, trouve le 2026-10-03 par les tests de bout en bout.
            case name === 'legal':
            // Le parcours invite (README ecrans 3 a 11) n'est jamais authentifie : l'envelopper
            // dans `AppLayout` par defaut plantait au rendu (`UserInfo` lit `user.avatar` sur un
            // `auth.user` qui vaut `null` pour un visiteur anonyme), page blanche silencieuse,
            // decouvert le 2026-09-22. Chaque page publique compose deja son propre habillage.
            case name.startsWith('public/'):
            // L'ecran projete du jeu de questions occupe tout l'ecran de la salle : aucun menu.
            case name === 'events/quiz-host':
            // Le mode jeu se projette aussi : rien du back-office a l'ecran (decision du 2026-12-07).
            case name === 'quiz-mode':
            case name === 'events/quiz-rehearsal-cards':
                return null;
            case name.startsWith('auth/'):
            // L'accueil des invitations sert aussi a un compte sans organisation : rien dans son
            // habillage ne doit supposer une organisation courante (TODO du 2026-10-07).
            case name === 'invitations':
                return AuthLayout;
            // Console d'exploitation de l'editeur : son propre menu, pas celui d'une organisation.
            case name.startsWith('console/'):
                return [ConsoleLayout, PageLayout];
            // Reglages personnels : leur propre sous-menu (profil, securite, organisations...).
            case name.startsWith('settings/'):
            case name === 'tenants/index':
                return [AppLayout, SettingsLayout];
            // Evenements et organisation : le menu de gauche suffit, pas de sous-menu.
            default:
                return [AppLayout, PageLayout];
        }
    },
    strictMode: true,
    defaults: {
        // Inertia remonte en haut de page apres chaque envoi de formulaire. Quand le serveur
        // renvoie la meme page (enregistrement, erreur de validation), ce saut fait perdre a
        // l'utilisateur l'endroit ou il travaillait : on garde la position, sauf si la reponse
        // mene ailleurs (creation d'un evenement qui ouvre sa fiche, par exemple).
        //
        // Une navigation vers une autre page passe par une transition de vue du navigateur
        // (fondu court, voir `::view-transition` dans app.css) : le changement se lit comme un
        // passage, pas comme un clignotement. Pas sur une visite qui garde l'etat de la page
        // (recherche, filtre, pagination) : le contenu change sur place, un fondu a chaque
        // frappe generait. Inertia s'en passe seul quand le navigateur ne la connait pas.
        visitOptions: (_href, options) =>
            options.method && options.method !== 'get'
                ? {
                      preserveScroll: (page) =>
                          options.preserveScroll === true ||
                          new URL(page.url, window.location.origin).pathname ===
                              window.location.pathname,
                  }
                : { viewTransition: options.preserveState !== true },
    },
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    // La barre qui avance en haut de l'ecran pendant une navigation. Inertia pose ses styles dans
    // une balise `<style>` : sans le nonce du document, la politique de securite du contenu (CSP)
    // la refuse et la barre reste invisible.
    nonce: documentCspNonce(''),
    progress: {
        // La couleur d'accent de la charte, qui suit le theme clair ou sombre. Un gris fonce ne
        // se voyait pas sur le fond sombre.
        color: 'var(--primary)',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Le service worker (PWA) : coquille hors ligne, billet et ecran de scan disponibles sans reseau.
registerServiceWorker();
