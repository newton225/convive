import { router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import { QuizQuestionForm } from '@/components/quiz/quiz-question-form';
import { QuizRoundNameForm } from '@/components/quiz/quiz-round-name-form';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import type { QuizQuestionSelection } from '@/hooks/use-quiz-question-selection';
import { useTranslation } from '@/hooks/use-translation';
import { destroy as destroyQuestion } from '@/routes/tenants/events/quiz/questions';
import { destroy as destroyRound } from '@/routes/tenants/events/quiz/rounds';
import type { QuizEditorQuestion, QuizEditorRound } from '@/types';

type Props = {
    tenantSlug: string;
    eventId: number;
    round: QuizEditorRound;
    canManage: boolean;
    selection: QuizQuestionSelection;
    onMove: (direction: -1 | 1) => void;
    isFirst: boolean;
    isLast: boolean;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * Une manche et ses questions, avec leurs bonnes reponses : ecran de preparation, reserve au
 * back-office.
 */
export function QuizRoundCard({
    tenantSlug,
    eventId,
    round,
    canManage,
    selection,
    onMove,
    isFirst,
    isLast,
    open,
    onOpenChange,
}: Props) {
    const { t } = useTranslation();
    const [renaming, setRenaming] = useState(false);
    const [editing, setEditing] = useState<QuizEditorQuestion | 'new' | null>(
        null,
    );
    const [deletingRound, setDeletingRound] = useState(false);
    const [deletingQuestion, setDeletingQuestion] =
        useState<QuizEditorQuestion | null>(null);
    const [processing, setProcessing] = useState(false);
    const hasPlayed = round.questions.some((question) => question.isPlayed);
    const selectableIds = round.questions
        .filter((question) => !question.isPlayed)
        .map((question) => question.id);
    const tickedCount = selectableIds.filter(selection.isSelected).length;
    const roundState =
        tickedCount === 0
            ? false
            : tickedCount === selectableIds.length
              ? true
              : 'indeterminate';

    const remove = (url: string, close: () => void) =>
        router.delete(url, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: close,
        });

    return (
        <Collapsible
            open={open}
            onOpenChange={onOpenChange}
            className="space-y-4 rounded-xl bg-white p-5 dark:bg-neutral-900"
            data-test="quiz-round"
        >
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-start gap-3">
                    {canManage && selectableIds.length > 0 ? (
                        <Checkbox
                            className="mt-1.5"
                            checked={roundState}
                            onCheckedChange={(checked) =>
                                selection.toggle(
                                    selectableIds,
                                    checked === true,
                                )
                            }
                            aria-label={t(
                                'quiz.editor.durations.select_round',
                                {
                                    name: round.name,
                                },
                            )}
                            data-test="quiz-round-select"
                        />
                    ) : null}
                    {/* Le titre deploie et reduit la manche ; case et fleches restent a part. */}
                    <h2>
                        <CollapsibleTrigger
                            className="group focus-visible:ring-ring flex items-start gap-2 rounded text-left focus-visible:ring-2 focus-visible:outline-none"
                            data-test="quiz-round-toggle"
                        >
                            <ChevronDown
                                className="mt-1.5 size-4 shrink-0 transition-transform duration-200 group-data-[state=closed]:-rotate-90"
                                aria-hidden="true"
                            />
                            <span>
                                <span className="block text-lg font-semibold">
                                    {round.name}
                                </span>
                                <span className="text-muted-foreground block text-sm">
                                    {t('quiz.editor.question_count', {
                                        count: round.questions.length,
                                    })}
                                </span>
                            </span>
                        </CollapsibleTrigger>
                    </h2>
                </div>
                {canManage ? (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="ghost"
                            size="icon"
                            disabled={isFirst}
                            onClick={() => onMove(-1)}
                            aria-label={t('quiz.editor.move_up')}
                        >
                            <ArrowUp />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            disabled={isLast}
                            onClick={() => onMove(1)}
                            aria-label={t('quiz.editor.move_down')}
                        >
                            <ArrowDown />
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                onOpenChange(true);
                                setRenaming(!renaming);
                            }}
                        >
                            <Pencil />
                            {t('quiz.editor.rename')}
                        </Button>
                        {hasPlayed ? null : (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setDeletingRound(true)}
                                data-test="quiz-round-delete"
                            >
                                <Trash2 />
                                {t('quiz.editor.delete_round.action')}
                            </Button>
                        )}
                    </div>
                ) : null}
            </header>

            {/* La hauteur glisse a l'ouverture et a la fermeture, sauf si l'appareil demande moins de mouvement. */}
            <CollapsibleContent className="data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down space-y-4 overflow-hidden motion-reduce:animate-none">
                {renaming ? (
                    <QuizRoundNameForm
                        tenantSlug={tenantSlug}
                        eventId={eventId}
                        round={round}
                        onDone={() => setRenaming(false)}
                    />
                ) : null}

                {round.questions.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        {t('quiz.editor.round_empty')}
                    </p>
                ) : (
                    <ol className="space-y-3">
                        {round.questions.map((question, index) => (
                            <li
                                key={question.id}
                                className="bg-muted/40 space-y-2 rounded-lg p-4"
                                data-test="quiz-question"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="flex items-start gap-3">
                                        {canManage && !question.isPlayed ? (
                                            <Checkbox
                                                className="mt-1"
                                                checked={selection.isSelected(
                                                    question.id,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    selection.toggle(
                                                        [question.id],
                                                        checked === true,
                                                    )
                                                }
                                                aria-label={t(
                                                    'quiz.editor.durations.select_question',
                                                    { number: index + 1 },
                                                )}
                                                data-test="quiz-question-select"
                                            />
                                        ) : null}
                                        <p className="font-medium">
                                            {index + 1}. {question.prompt}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <StatusBadge tone="neutral">
                                            {t(`quiz.types.${question.type}`)}
                                        </StatusBadge>
                                        <span className="text-muted-foreground text-xs">
                                            {question.durationSeconds} s
                                        </span>
                                        {question.isPlayed ? (
                                            <StatusBadge tone="success">
                                                {t('quiz.editor.played')}
                                            </StatusBadge>
                                        ) : null}
                                    </div>
                                </div>
                                <ul className="grid gap-1 text-sm sm:grid-cols-2">
                                    {question.options.map((option) => (
                                        <li
                                            key={option.id}
                                            className={
                                                option.isCorrect
                                                    ? 'font-semibold'
                                                    : 'text-muted-foreground'
                                            }
                                        >
                                            {question.type === 'true_false'
                                                ? t(
                                                      option.label === 'Vrai'
                                                          ? 'quiz.true'
                                                          : 'quiz.false',
                                                  )
                                                : `${option.label}. ${option.text}`}
                                            {option.isCorrect
                                                ? ` (${t('quiz.editor.fields.correct')})`
                                                : null}
                                        </li>
                                    ))}
                                </ul>
                                {canManage && !question.isPlayed ? (
                                    <div className="flex gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setEditing(question)}
                                            data-test="quiz-question-edit"
                                        >
                                            <Pencil />
                                            {t('quiz.editor.edit_question')}
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setDeletingQuestion(question)
                                            }
                                            data-test="quiz-question-delete"
                                        >
                                            <Trash2 />
                                            {t(
                                                'quiz.editor.delete_question.action',
                                            )}
                                        </Button>
                                    </div>
                                ) : null}
                            </li>
                        ))}
                    </ol>
                )}

                {canManage ? (
                    <Button
                        variant="outline"
                        onClick={() => setEditing('new')}
                        data-test="quiz-question-add"
                    >
                        <Plus />
                        {t('quiz.editor.add_question')}
                    </Button>
                ) : null}
            </CollapsibleContent>

            {editing !== null ? (
                <QuizQuestionForm
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setEditing(null);
                        }
                    }}
                    tenantSlug={tenantSlug}
                    eventId={eventId}
                    roundId={round.id}
                    question={editing === 'new' ? null : editing}
                />
            ) : null}

            <ConfirmActionDialog
                open={deletingRound}
                onOpenChange={setDeletingRound}
                title={t('quiz.editor.delete_round.title')}
                description={t('quiz.editor.delete_round.description', {
                    name: round.name,
                    count: round.questions.length,
                })}
                confirmLabel={t('quiz.editor.delete_round.confirm')}
                destructive
                processing={processing}
                onConfirm={() =>
                    remove(
                        destroyRound([tenantSlug, eventId, round.id]).url,
                        () => setDeletingRound(false),
                    )
                }
            />
            <ConfirmActionDialog
                open={deletingQuestion !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingQuestion(null);
                    }
                }}
                title={t('quiz.editor.delete_question.title')}
                description={t('quiz.editor.delete_question.description', {
                    prompt: deletingQuestion?.prompt ?? '',
                })}
                confirmLabel={t('quiz.editor.delete_question.confirm')}
                destructive
                processing={processing}
                onConfirm={() =>
                    deletingQuestion &&
                    remove(
                        destroyQuestion([
                            tenantSlug,
                            eventId,
                            deletingQuestion.id,
                        ]).url,
                        () => setDeletingQuestion(null),
                    )
                }
            />
        </Collapsible>
    );
}
