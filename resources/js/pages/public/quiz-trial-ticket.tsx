import { Head } from '@inertiajs/react';
import { BrandColorStyle } from '@/components/brand-color-style';
import { QuizConviveSignature } from '@/components/quiz/quiz-convive-signature';
import { QuizPlayButton } from '@/components/quiz/quiz-play-button';
import { QuizRehearsalRibbon } from '@/components/quiz/quiz-rehearsal-ribbon';
import { Card, CardContent } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';

type Props = {
    event: { name: string; colors: { primary: string; secondary: string } };
    tenant: { displayName: string; logoUrl: string | null };
    ticket: { name: string; entered: boolean };
    playUrl: string;
    requiresArrival: boolean;
};

/**
 * Le billet fictif de la partie d'essai, tel qu'un invite le recoit par WhatsApp (decision du
 * 2026-12-08) : le meme bouton « Jouer » et la meme consigne que sur un vrai billet.
 */
export default function PublicQuizTrialTicket({
    event,
    tenant,
    ticket,
    playUrl,
    requiresArrival,
}: Props) {
    const { t } = useTranslation();

    return (
        <div className="bg-background flex min-h-screen flex-col items-center p-4">
            <BrandColorStyle colors={event.colors} />
            <Head title={t('quiz.rehearsal.ticket_title')} />
            <QuizRehearsalRibbon />

            <main className="w-full max-w-md space-y-4 pt-8">
                <header className="space-y-1 text-center">
                    {tenant.logoUrl ? (
                        <img
                            src={tenant.logoUrl}
                            alt={tenant.displayName}
                            className="mx-auto h-10 object-contain"
                        />
                    ) : null}
                    <h1 className="text-xl font-semibold">{event.name}</h1>
                </header>

                <Card data-test="quiz-trial-ticket">
                    <CardContent className="space-y-1 py-6 text-center">
                        <p className="text-muted-foreground text-sm">
                            {t('quiz.rehearsal.ticket_title')}
                        </p>
                        <p className="text-2xl font-semibold">{ticket.name}</p>
                        {requiresArrival && !ticket.entered ? (
                            <p className="text-sm">
                                {t('quiz.rehearsal.ticket_not_entered')}
                            </p>
                        ) : null}
                    </CardContent>
                </Card>

                <QuizPlayButton
                    url={playUrl}
                    requiresArrival={requiresArrival}
                />
            </main>

            <QuizConviveSignature />
        </div>
    );
}
