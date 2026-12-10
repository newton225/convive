import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleCheck,
    MessageCircle,
    Printer,
    ScanLine,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { show } from '@/routes/tenants/events/quiz';
import { enter } from '@/routes/tenants/events/quiz/rehearsal/cards';
import type { QuizRehearsalTicket } from '@/types';

type Props = {
    tenant: { slug: string };
    event: { id: number; name: string };
    requiresArrival: boolean;
    cards: QuizRehearsalTicket[];
};

/**
 * Les cartes fictives de la partie d'essai (decision du 2026-12-08) : a scanner a l'ecran ou a
 * imprimer, avec l'entree simulee. Sans menu, pour une impression propre.
 */
export default function QuizRehearsalCards({
    tenant,
    event,
    requiresArrival,
    cards,
}: Props) {
    const { t } = useTranslation();
    const target: [string, number] = [tenant.slug, event.id];

    return (
        <div className="min-h-screen space-y-6 bg-white p-6 text-black">
            <Head title={t('quiz.rehearsal.cards_title')} />

            <div className="flex flex-wrap items-center gap-3 print:hidden">
                <Button variant="secondary" asChild>
                    <Link href={show(target).url}>
                        <ArrowLeft />
                        {t('quiz.rehearsal.back')}
                    </Link>
                </Button>
                <Button
                    variant="secondary"
                    onClick={() => window.print()}
                    data-test="quiz-rehearsal-print"
                >
                    <Printer />
                    {t('quiz.rehearsal.print')}
                </Button>
            </div>

            <header className="space-y-1">
                <h1 className="text-xl font-semibold">
                    {t('quiz.rehearsal.cards_title')} · {event.name}
                </h1>
                <p className="text-sm print:hidden">
                    {requiresArrival
                        ? t('quiz.rehearsal.cards_entry_required')
                        : t('quiz.rehearsal.cards_entry_free')}
                </p>
            </header>

            <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,22rem),1fr))] gap-4">
                {cards.map((card) => (
                    <li
                        key={card.id}
                        className="flex break-inside-avoid flex-col items-center gap-2 rounded-lg border-2 border-dashed p-4"
                        data-test="quiz-rehearsal-ticket"
                    >
                        <p className="text-sm font-semibold uppercase">
                            {t('quiz.rehearsal.card_badge')}
                        </p>
                        <img
                            src={card.qr}
                            alt={card.name}
                            className="size-80 max-w-full print:size-60"
                        />
                        <p className="font-semibold">{card.name}</p>
                        {card.entered ? (
                            <p className="flex items-center gap-1 text-sm print:hidden">
                                <CircleCheck
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('quiz.rehearsal.entered')}
                            </p>
                        ) : (
                            <Button
                                size="sm"
                                className="print:hidden"
                                onClick={() =>
                                    router.post(
                                        enter([tenant.slug, event.id, card.id])
                                            .url,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                                data-test="quiz-rehearsal-enter"
                            >
                                <ScanLine />
                                {t('quiz.rehearsal.enter')}
                            </Button>
                        )}
                        {/* Ouvre WhatsApp avec le message pret : on choisit le destinataire, sans frais. */}
                        {card.ticketUrl ? (
                            <Button
                                // Couleurs fixes : la page reste blanche meme en mode sombre, pour l'impression.
                                size="sm"
                                className="bg-green-700 text-white hover:bg-green-800 print:hidden"
                                asChild
                            >
                                <a
                                    href={`https://wa.me/?text=${encodeURIComponent(
                                        t('quiz.rehearsal.whatsapp_message', {
                                            event: event.name,
                                            name: card.name,
                                            link: card.ticketUrl,
                                        }),
                                    )}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    data-test="quiz-rehearsal-whatsapp"
                                >
                                    <MessageCircle />
                                    {t('quiz.rehearsal.whatsapp')}
                                </a>
                            </Button>
                        ) : null}
                    </li>
                ))}
            </ul>
        </div>
    );
}
