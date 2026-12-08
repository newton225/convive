import { Link } from '@inertiajs/react';
import { Gamepad2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

/**
 * « Jouer au jeu de questions », sous un billet : le chemin par lequel un invite rejoint le jeu
 * depuis le telephone qui porte son billet.
 */
export function QuizPlayButton({ url }: { url: string }) {
    const { t } = useTranslation();

    return (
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
    );
}
