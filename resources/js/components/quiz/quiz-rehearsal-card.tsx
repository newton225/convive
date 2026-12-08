import { Link, router } from '@inertiajs/react';
import {
    FlaskConical,
    IdCard,
    Presentation,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import {
    cards,
    destroy,
    host,
    store,
} from '@/routes/tenants/events/quiz/rehearsal';
import type { QuizRehearsalSource, QuizRehearsalSummary } from '@/types';

type Props = {
    tenantSlug: string;
    eventId: number;
    rehearsal: QuizRehearsalSummary | null;
    canManage: boolean;
    hasQuestions: boolean;
};

type Pending = 'restart' | 'erase' | null;

/**
 * La partie d'essai (decisions du 2026-12-07 et du 2026-12-08) : vos questions copiees ou des
 * questions de demonstration, avec au choix des cartes fictives. Le vrai jeu n'est jamais touche.
 * Recommencer et effacer passent par une confirmation qui dit ce qui disparait.
 */
export function QuizRehearsalCard({
    tenantSlug,
    eventId,
    rehearsal,
    canManage,
    hasQuestions,
}: Props) {
    const { t } = useTranslation();
    const target: [string, number] = [tenantSlug, eventId];
    const [pending, setPending] = useState<Pending>(null);
    const [processing, setProcessing] = useState(false);
    const [source, setSource] = useState<QuizRehearsalSource>(
        hasQuestions ? 'real' : 'demo',
    );
    const [cardCount, setCardCount] = useState('3');
    const [error, setError] = useState<string>();

    const options = {
        preserveScroll: true,
        onStart: () => {
            setProcessing(true);
            setError(undefined);
        },
        onError: (errors: Record<string, string>) =>
            setError(errors.cards ?? errors.source ?? errors.target_event_id),
        onFinish: () => {
            setProcessing(false);
            setPending(null);
        },
    };
    const prepare = () =>
        router.post(
            store(target).url,
            { source, cards: cardCount === '' ? 0 : Number(cardCount) },
            options,
        );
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
                      : [
                            t(`quiz.rehearsal.source_${rehearsal.source}`),
                            t('quiz.rehearsal.questions', {
                                count: rehearsal.questionCount,
                            }),
                            t('quiz.rehearsal.cards_count', {
                                count: rehearsal.cardCount,
                            }),
                            t('quiz.rehearsal.players', {
                                count: rehearsal.playerCount,
                            }),
                        ].join(' · ')}
            </p>

            {canManage ? (
                <div className="grid gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <div className="grid gap-2">
                        <Label htmlFor="quiz-rehearsal-source">
                            {t('quiz.rehearsal.source')}
                        </Label>
                        <Select
                            value={source}
                            onValueChange={(value) =>
                                setSource(value === 'real' ? 'real' : 'demo')
                            }
                        >
                            <SelectTrigger
                                id="quiz-rehearsal-source"
                                data-test="quiz-rehearsal-source"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    value="real"
                                    disabled={!hasQuestions}
                                >
                                    {t('quiz.rehearsal.source_real')}
                                </SelectItem>
                                <SelectItem value="demo">
                                    {t('quiz.rehearsal.source_demo')}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="quiz-rehearsal-cards">
                            {t('quiz.rehearsal.cards')}
                        </Label>
                        <Input
                            id="quiz-rehearsal-cards"
                            type="number"
                            min={0}
                            max={50}
                            value={cardCount}
                            onChange={(event) =>
                                setCardCount(event.target.value)
                            }
                            data-test="quiz-rehearsal-cards"
                        />
                    </div>
                    <p className="text-muted-foreground text-sm sm:col-span-2">
                        {source === 'real'
                            ? t('quiz.rehearsal.real_warning')
                            : t('quiz.rehearsal.cards_help')}
                    </p>
                </div>
            ) : null}
            <InputError message={error} />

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
                {canManage && rehearsal !== null && rehearsal.cardCount > 0 ? (
                    <Button variant="outline" asChild>
                        <Link
                            href={cards(target).url}
                            data-test="quiz-rehearsal-cards-link"
                        >
                            <IdCard />
                            {t('quiz.rehearsal.show_cards')}
                        </Link>
                    </Button>
                ) : null}
                {rehearsal !== null &&
                rehearsal.canHost &&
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
