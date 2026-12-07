import { router } from '@inertiajs/react';
import { FlaskConical, Presentation, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { destroy, host, store } from '@/routes/tenants/events/quiz/rehearsal';
import type { QuizRehearsalSummary } from '@/types';

type Props = {
    tenantSlug: string;
    eventId: number;
    rehearsal: QuizRehearsalSummary | null;
    canManage: boolean;
    canHost: boolean;
};

type Pending = 'restart' | 'erase' | null;

/**
 * La partie d'essai (decision du 2026-12-07) : questions de demonstration, telephones sans billet,
 * le vrai jeu jamais touche. Recommencer et effacer passent par une confirmation qui dit ce qui
 * disparait.
 */
export function QuizRehearsalCard({
    tenantSlug,
    eventId,
    rehearsal,
    canManage,
    canHost,
}: Props) {
    const { t } = useTranslation();
    const target: [string, number] = [tenantSlug, eventId];
    const [pending, setPending] = useState<Pending>(null);
    const [processing, setProcessing] = useState(false);

    const options = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
            setProcessing(false);
            setPending(null);
        },
    };
    const prepare = () => router.post(store(target).url, {}, options);
    const erase = () => router.delete(destroy(target).url, options);

    return (
        <section
            className="space-y-3 rounded-xl bg-white p-5 dark:bg-neutral-900"
            data-test="quiz-rehearsal"
        >
            <h2 className="flex items-center gap-2 font-semibold">
                <FlaskConical className="size-4" aria-hidden="true" />
                {t('quiz.rehearsal.title')}
            </h2>
            <p className="text-muted-foreground text-sm">
                {t('quiz.rehearsal.description')}
            </p>

            <p className="text-sm" data-test="quiz-rehearsal-status">
                {rehearsal === null
                    ? t('quiz.rehearsal.none')
                    : rehearsal.phase === 'ended'
                      ? t('quiz.rehearsal.ended')
                      : `${t('quiz.rehearsal.questions', { count: rehearsal.questionCount })} · ${t('quiz.rehearsal.players', { count: rehearsal.playerCount })}`}
            </p>

            <div className="flex flex-wrap gap-2">
                {canManage ? (
                    <Button
                        variant="outline"
                        disabled={processing}
                        onClick={() =>
                            rehearsal === null
                                ? prepare()
                                : setPending('restart')
                        }
                        data-test="quiz-rehearsal-prepare"
                    >
                        {rehearsal === null ? <FlaskConical /> : <RotateCcw />}
                        {rehearsal === null
                            ? t('quiz.rehearsal.prepare')
                            : t('quiz.rehearsal.restart')}
                    </Button>
                ) : null}
                {canHost &&
                rehearsal !== null &&
                rehearsal.phase !== 'ended' ? (
                    <Button asChild>
                        <a
                            href={host(target).url}
                            target="_blank"
                            rel="noopener"
                            data-test="quiz-rehearsal-host"
                        >
                            <Presentation />
                            {t('quiz.rehearsal.host')}
                        </a>
                    </Button>
                ) : null}
                {canManage && rehearsal !== null ? (
                    <Button
                        variant="ghost"
                        className="text-destructive"
                        disabled={processing}
                        onClick={() => setPending('erase')}
                        data-test="quiz-rehearsal-erase"
                    >
                        <Trash2 />
                        {t('quiz.rehearsal.erase')}
                    </Button>
                ) : null}
            </div>

            <ConfirmActionDialog
                open={pending !== null}
                onOpenChange={(open) => (open ? null : setPending(null))}
                title={
                    pending === 'erase'
                        ? t('quiz.rehearsal.erase_title')
                        : t('quiz.rehearsal.restart_title')
                }
                description={
                    pending === 'erase'
                        ? t('quiz.rehearsal.erase_description')
                        : t('quiz.rehearsal.restart_description')
                }
                confirmLabel={
                    pending === 'erase'
                        ? t('quiz.rehearsal.erase')
                        : t('quiz.rehearsal.restart')
                }
                destructive
                processing={processing}
                onConfirm={pending === 'erase' ? erase : prepare}
                testId="quiz-rehearsal-confirm"
            />
        </section>
    );
}
