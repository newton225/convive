import { Head, Link, router } from '@inertiajs/react';
import { LogOut, Play, Presentation } from 'lucide-react';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import { QuizGuideDialog } from '@/components/quiz/quiz-guide-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { formatDateTime } from '@/lib/format-date';
import { dashboard } from '@/routes';
import { host } from '@/routes/tenants/events/quiz';
import type { QuizModeGame } from '@/types';

type Props = {
    tenant: { slug: string; displayName: string };
    games: QuizModeGame[];
};

/**
 * Le mode jeu (decision du 2026-12-07) : la page que l'animateur ouvre avant de projeter. Ni menu, ni
 * chiffres, ni invites : seulement les jeux prets, pour lancer l'ecran d'animation sans montrer a la
 * salle le reste de l'espace.
 */
export default function QuizMode({ tenant, games }: Props) {
    const { t, locale } = useTranslation();
    const [opening, setOpening] = useState<QuizModeGame | null>(null);

    return (
        <>
            <Head title={t('quiz.mode.title')} />

            <div className="bg-background flex min-h-screen flex-col">
                <header className="flex flex-wrap items-center justify-between gap-3 border-b px-6 py-4">
                    <div className="flex items-center gap-3">
                        <Presentation
                            className="text-primary size-6"
                            aria-hidden="true"
                        />
                        <div>
                            <h1 className="text-lg font-semibold">
                                {t('quiz.mode.title')}
                            </h1>
                            <p className="text-muted-foreground text-sm">
                                {tenant.displayName}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <QuizGuideDialog />
                        <Button variant="ghost" asChild>
                            <Link
                                href={dashboard(tenant.slug)}
                                data-test="quiz-mode-exit"
                            >
                                <LogOut />
                                {t('quiz.mode.exit')}
                            </Link>
                        </Button>
                    </div>
                </header>

                <main className="mx-auto w-full max-w-3xl flex-1 space-y-6 px-6 py-8">
                    <div className="space-y-1">
                        <p>{t('quiz.mode.description')}</p>
                        <p className="text-muted-foreground text-sm">
                            {t('quiz.mode.tip')}
                        </p>
                    </div>

                    {games.length === 0 ? (
                        <p
                            className="text-muted-foreground rounded-xl bg-white p-6 dark:bg-neutral-900"
                            data-test="quiz-mode-empty"
                        >
                            {t('quiz.mode.empty')}
                        </p>
                    ) : (
                        <ul className="space-y-3">
                            {games.map((game) => (
                                <li
                                    key={game.eventId}
                                    className="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-5 dark:bg-neutral-900"
                                    data-test="quiz-mode-game"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <p className="font-semibold">
                                            {game.name}
                                        </p>
                                        <p className="text-muted-foreground text-sm">
                                            {[
                                                game.startsAt
                                                    ? formatDateTime(
                                                          game.startsAt,
                                                          locale,
                                                      )
                                                    : null,
                                                t('quiz.mode.questions', {
                                                    count: game.questionCount,
                                                }),
                                                game.started
                                                    ? t('quiz.mode.started')
                                                    : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <Button
                                        onClick={() => setOpening(game)}
                                        data-test="quiz-mode-host"
                                    >
                                        <Play />
                                        {game.started
                                            ? t('quiz.mode.resume')
                                            : t('quiz.mode.host')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </main>
            </div>
            {/* Le meme garde-fou que sur la page du jeu : on confirme avant d'ouvrir l'ecran du vrai jeu. */}
            <ConfirmActionDialog
                open={opening !== null}
                onOpenChange={(open) => (open ? null : setOpening(null))}
                title={t('quiz.editor.host_confirm.title')}
                description={t('quiz.editor.host_confirm.description', {
                    event: opening?.name ?? '',
                })}
                confirmLabel={t('quiz.editor.host_confirm.confirm')}
                testId="quiz-mode-host-confirm"
                onConfirm={() =>
                    opening &&
                    router.visit(host([tenant.slug, opening.eventId]).url)
                }
            />
        </>
    );
}
