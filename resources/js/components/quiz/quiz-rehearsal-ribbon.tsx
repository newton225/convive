import { cn } from '@/lib/utils';
import { useTranslation } from '@/hooks/use-translation';

type Props = {
    size?: 'screen' | 'phone';
};

/**
 * Le ruban « Essai » en travers du coin superieur gauche (demande du 2026-12-08) : sur l'ecran projete
 * comme sur le telephone, on voit au premier coup d'oeil que ce n'est pas la vraie partie. Rouge franc
 * et mot ecrit : la couleur de marque pourrait se confondre avec le fond. Il ne capte aucun clic.
 */
export function QuizRehearsalRibbon({ size = 'phone' }: Props) {
    const { t } = useTranslation();

    return (
        <div
            className={cn(
                'pointer-events-none fixed top-0 left-0 z-40 overflow-hidden',
                size === 'screen' ? 'size-48' : 'size-28',
            )}
            data-test="quiz-rehearsal-ribbon"
        >
            <p
                className={cn(
                    'absolute -rotate-45 border-y-2 border-white bg-red-600 text-center font-bold tracking-widest text-white uppercase shadow-lg',
                    size === 'screen'
                        ? 'top-12 -left-16 w-64 py-2 text-3xl'
                        : 'top-6 -left-10 w-40 py-1 text-sm',
                )}
            >
                {t('quiz.rehearsal.ribbon')}
            </p>
        </div>
    );
}
