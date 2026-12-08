import AppLogoIcon from '@/components/app-logo-icon';
import { useTranslation } from '@/hooks/use-translation';

/**
 * La signature de Convive au pied du jeu sur le telephone de l'invite (demande du 2026-12-08).
 * Discrete et sans lien : un toucher ne doit pas faire quitter la partie.
 */
export function QuizConviveSignature() {
    const { t } = useTranslation();

    return (
        <footer
            className="text-muted-foreground mt-auto flex items-center justify-center gap-2 pt-8 pb-2 text-xs"
            data-test="quiz-signature"
        >
            <AppLogoIcon className="size-4 fill-current" aria-hidden="true" />
            {t('quiz.guest.powered_by')}
        </footer>
    );
}
