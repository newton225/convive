import { Head, Link, router } from '@inertiajs/react';
import { Presentation, Trophy } from 'lucide-react';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import Heading from '@/components/heading';
import { ProductTourButton } from '@/components/product-tour-button';
import { QuizCopyDialog } from '@/components/quiz/quiz-copy-dialog';
import { QuizDurationsForm } from '@/components/quiz/quiz-durations-form';
import { QuizGuideDialog } from '@/components/quiz/quiz-guide-dialog';
import { QuizImportDialog } from '@/components/quiz/quiz-import-dialog';
import { QuizRehearsalCard } from '@/components/quiz/quiz-rehearsal-card';
import { QuizRoundCard } from '@/components/quiz/quiz-round-card';
import { QuizRoundNameForm } from '@/components/quiz/quiz-round-name-form';
import { QuizRoundsToolbar } from '@/components/quiz/quiz-rounds-toolbar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useQuizQuestionSelection } from '@/hooks/use-quiz-question-selection';
import { useQuizRoundsDisplay } from '@/hooks/use-quiz-rounds-display';
import { translate, useTranslation } from '@/hooks/use-translation';
import { can, Permission } from '@/lib/permissions';
import { index as eventsIndex } from '@/routes/tenants/events';
import { host, settings, show, winners } from '@/routes/tenants/events/quiz';
import { reorder } from '@/routes/tenants/events/quiz/rounds';
import type {
    QuizCopyTarget,
    QuizEditor,
    QuizRehearsalSummary,
    TenantPermissions,
    Translations,
} from '@/types';

type Props = {
    tenant: { slug: string };
    event: { id: number; name: string };
    permissions: TenantPermissions;
    quiz: QuizEditor;
    copyTargets: QuizCopyTarget[];
    rehearsal: QuizRehearsalSummary | null;
};

/**
 * Preparer le jeu de questions d'un evenement : reglage d'acces, partie d'essai, manches, questions,
 * importation, et liens vers l'animation et les gagnants.
 */
export default function EventQuiz({
    tenant,
    event,
    permissions,
    quiz,
    copyTargets,
    rehearsal,
}: Props) {
    const { t } = useTranslation();
    const canManage = can(permissions, Permission.QuizManage);
    const canHost = can(permissions, Permission.QuizHost);
    const target: [string, number] = [tenant.slug, event.id];
    const [confirmHost, setConfirmHost] = useState(false);
    const selection = useQuizQuestionSelection(quiz.rounds);
    const display = useQuizRoundsDisplay(quiz.rounds.map((round) => round.id));

    const move = (index: number, direction: -1 | 1) => {
        const ids = quiz.rounds.map((round) => round.id);
        const [moved] = ids.splice(index, 1);
        ids.splice(index + direction, 0, moved);
        router.put(reorder(target).url, { ids }, { preserveScroll: true });
    };

    return (
        <>
            <Head title={t('quiz.title')} />

            <div className="flex flex-col space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title={t('quiz.title')}
                        description={`${event.name} · ${t('quiz.description')}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <ProductTourButton tour="quiz" />
                        <QuizGuideDialog />
                        {canManage ? (
                            <div data-tour="quiz-import">
                                <QuizImportDialog
                                    tenantSlug={tenant.slug}
                                    eventId={event.id}
                                />
                            </div>
                        ) : null}
                        {canManage &&
                        quiz.rounds.some(
                            (round) => round.questions.length > 0,
                        ) ? (
                            <QuizCopyDialog
                                tenantSlug={tenant.slug}
                                eventId={event.id}
                                targets={copyTargets}
                            />
                        ) : null}
                        {canHost ? (
                            <>
                                <Button variant="outline" asChild>
                                    <Link
                                        href={winners(target).url}
                                        data-test="quiz-winners-link"
                                        data-tour="quiz-winners"
                                    >
                                        <Trophy />
                                        {t('quiz.editor.winners_link')}
                                    </Link>
                                </Button>
                                <Button
                                    onClick={() => setConfirmHost(true)}
                                    data-test="quiz-host-link"
                                    data-tour="quiz-host"
                                >
                                    <Presentation />
                                    {t('quiz.editor.host_link')}
                                </Button>
                            </>
                        ) : null}
                    </div>
                </div>

                <section
                    data-tour="quiz-settings"
                    className="space-y-2 rounded-xl bg-white p-5 dark:bg-neutral-900"
                >
                    <h2 className="font-semibold">
                        {t('quiz.editor.settings_title')}
                    </h2>
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="quiz-requires-arrival"
                            checked={quiz.requiresArrival}
                            disabled={!canManage}
                            onCheckedChange={(checked) =>
                                router.put(
                                    settings(target).url,
                                    { requires_arrival: checked === true },
                                    { preserveScroll: true },
                                )
                            }
                            data-test="quiz-requires-arrival"
                        />
                        <div className="space-y-1">
                            <Label htmlFor="quiz-requires-arrival">
                                {t('quiz.editor.requires_arrival')}
                            </Label>
                            <p className="text-muted-foreground text-sm">
                                {t('quiz.editor.requires_arrival_help')}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="quiz-shuffle"
                            checked={quiz.shuffleQuestions}
                            disabled={!canManage || quiz.started}
                            onCheckedChange={(checked) =>
                                router.put(
                                    settings(target).url,
                                    { shuffle_questions: checked === true },
                                    { preserveScroll: true },
                                )
                            }
                            data-test="quiz-shuffle"
                        />
                        <div className="space-y-1">
                            <Label htmlFor="quiz-shuffle">
                                {t('quiz.editor.shuffle')}
                            </Label>
                            <p className="text-muted-foreground text-sm">
                                {t('quiz.editor.shuffle_help')}
                            </p>
                        </div>
                    </div>
                </section>

                {canManage || canHost ? (
                    <div data-tour="quiz-rehearsal">
                        <QuizRehearsalCard
                            tenantSlug={tenant.slug}
                            eventId={event.id}
                            rehearsal={rehearsal}
                            canManage={canManage}
                            hasQuestions={quiz.rounds.some(
                                (round) => round.questions.length > 0,
                            )}
                        />
                    </div>
                ) : null}

                {canManage && quiz.rounds.length > 0 ? (
                    <QuizDurationsForm
                        tenantSlug={tenant.slug}
                        eventId={event.id}
                        selectedIds={selection.selectedIds}
                        onClear={selection.clear}
                    />
                ) : null}

                {quiz.rounds.length > 0 ? (
                    <div data-tour="quiz-rounds">
                        <QuizRoundsToolbar display={display} />
                    </div>
                ) : null}

                {quiz.rounds.length === 0 ? (
                    <p
                        className="text-muted-foreground rounded-xl bg-white p-5 text-sm dark:bg-neutral-900"
                        data-test="quiz-empty"
                    >
                        {t('quiz.editor.empty')}
                    </p>
                ) : (
                    quiz.rounds.map((round, index) => (
                        <QuizRoundCard
                            key={round.id}
                            tenantSlug={tenant.slug}
                            eventId={event.id}
                            round={round}
                            canManage={canManage}
                            selection={selection}
                            onMove={(direction) => move(index, direction)}
                            isFirst={index === 0}
                            isLast={index === quiz.rounds.length - 1}
                            open={display.isOpen(round.id)}
                            onOpenChange={(open) =>
                                display.toggle(round.id, open)
                            }
                        />
                    ))
                )}

                {canManage ? (
                    <section className="rounded-xl bg-white p-5 dark:bg-neutral-900">
                        <QuizRoundNameForm
                            tenantSlug={tenant.slug}
                            eventId={event.id}
                        />
                    </section>
                ) : null}
                {/* Le vrai jeu, a ne pas confondre avec l'essai : on le confirme avant d'ouvrir l'ecran. */}
                <ConfirmActionDialog
                    open={confirmHost}
                    onOpenChange={setConfirmHost}
                    title={t('quiz.editor.host_confirm.title')}
                    description={t('quiz.editor.host_confirm.description', {
                        event: event.name,
                    })}
                    confirmLabel={t('quiz.editor.host_confirm.confirm')}
                    testId="quiz-host-link-confirm"
                    onConfirm={() => {
                        setConfirmHost(false);
                        window.open(host(target).url, '_blank', 'noopener');
                    }}
                />
            </div>
        </>
    );
}

EventQuiz.layout = (props: {
    tenant: { slug: string };
    event: { id: number };
    translations: Translations;
}) => ({
    breadcrumbs: [
        {
            title: translate(props.translations, 'events.title'),
            href: eventsIndex(props.tenant.slug),
        },
        {
            title: translate(props.translations, 'quiz.title'),
            href: show([props.tenant.slug, props.event.id]),
        },
    ],
});
