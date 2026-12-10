import { Link } from '@inertiajs/react';
import { Gamepad2, Trophy } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

type Props = {
    url: string;
    // La consigne ne parle de l'entree que si le jeu l'exige.
    requiresArrival: boolean;
    // Jeu termine : le bouton mene aux resultats, la consigne n'a plus d'objet.
    ended?: boolean;
};

/**
 * « Jouer au jeu de questions », sous un billet, avec la consigne pour l'invite (decision du
 * 2026-12-08) : c'est le chemin par lequel il rejoint le jeu depuis le telephone qui porte son billet.
 */
export function QuizPlayButton({ url, requiresArrival, ended }: Props) {
    const { t } = useTranslation();
    const steps = [
        ...(requiresArrival ? ['how_arrival'] : []),
        'how_open',
        'how_answer',
        'how_scoring',
    ];

    if (ended) {
        return (
            <Button
                asChild
                size="lg"
                variant="secondary"
                className="h-12 w-full"
                data-test="ticket-quiz-results"
            >
                <Link href={url}>
                    <Trophy aria-hidden="true" />
                    {t('quiz.guest.my_results')}
                </Link>
            </Button>
        );
    }

    return (
        <section className="bg-card space-y-3 rounded-xl p-4">
            <Button
                asChild
                size="lg"
                className="h-12 w-full"
                data-test="ticket-play-quiz"
            >
                <Link href={url}>
                    <Gamepad2 aria-hidden="true" />
                    {t('quiz.guest.play')}
                </Link>
            </Button>
            <div className="space-y-2 text-sm" data-test="ticket-quiz-how">
                <h3 className="font-semibold">{t('quiz.guest.how_title')}</h3>
                <ol className="list-decimal space-y-1 pl-5">
                    {steps.map((step) => (
                        <li key={step}>{t(`quiz.guest.${step}`)}</li>
                    ))}
                </ol>
                <p className="text-muted-foreground">
                    {t('quiz.guest.how_one_phone')}
                </p>
            </div>
        </section>
    );
}
