import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import DataTable from '@/components/data-table';
import type { PaginationMeta } from '@/components/list-pagination';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { handedOut } from '@/routes/tenants/events/quiz/draws';
import type { QuizDrawRow } from '@/types';

type Props = {
    target: [string, number];
    rows: QuizDrawRow[];
    meta: PaginationMeta;
    onPageChange: (page: number) => void;
};

/**
 * Les tirages du jeu, un par question jouee : qui a gagne, et si le lot a ete remis apres
 * verification de son billet.
 */
export function QuizDrawsTable({ target, rows, meta, onPageChange }: Props) {
    const { t } = useTranslation();
    const [handing, setHanding] = useState<QuizDrawRow | null>(null);
    const [processing, setProcessing] = useState(false);

    const columns: ColumnDef<QuizDrawRow>[] = [
        {
            id: 'question',
            header: t('quiz.winners.columns.question'),
            enableSorting: false,
            cell: ({ row }) => (
                <p className="max-w-md">
                    <span className="text-muted-foreground mr-1">
                        {row.original.questionPosition}.
                    </span>
                    {row.original.prompt}
                </p>
            ),
        },
        {
            id: 'winner',
            header: t('quiz.winners.columns.winner'),
            enableSorting: false,
            cell: ({ row }) =>
                row.original.winner ? (
                    <div className="space-y-0.5">
                        <p className="font-medium">
                            {row.original.winner.name}
                        </p>
                        {row.original.winner.reference ? (
                            <p className="text-muted-foreground font-mono text-xs">
                                {row.original.winner.reference}
                            </p>
                        ) : null}
                    </div>
                ) : (
                    <span className="text-muted-foreground">
                        {t('quiz.winners.no_winner')}
                    </span>
                ),
        },
        {
            id: 'table',
            header: t('quiz.winners.columns.table'),
            enableSorting: false,
            cell: ({ row }) => row.original.winner?.tableNumber ?? '',
        },
        {
            id: 'prize',
            header: t('quiz.winners.columns.prize'),
            enableSorting: false,
            cell: ({ row }) => {
                if (!row.original.winner) {
                    return null;
                }

                return row.original.handedOutAt ? (
                    <StatusBadge tone="success">
                        {t('quiz.winners.handed_out')}
                    </StatusBadge>
                ) : (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setHanding(row.original)}
                        data-test="quiz-hand-out"
                    >
                        {t('quiz.winners.mark_handed_out')}
                    </Button>
                );
            },
        },
    ];

    return (
        <>
            <DataTable
                columns={columns}
                data={rows}
                meta={meta}
                onPageChange={onPageChange}
                rowTestId="quiz-draw-row"
                emptyState={
                    <p className="text-muted-foreground text-sm">
                        {t('quiz.winners.empty')}
                    </p>
                }
            />

            <ConfirmActionDialog
                open={handing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setHanding(null);
                    }
                }}
                title={t('quiz.winners.handed_out_confirm.title')}
                description={t('quiz.winners.handed_out_confirm.description', {
                    name: handing?.winner?.name ?? '',
                })}
                confirmLabel={t('quiz.winners.handed_out_confirm.confirm')}
                processing={processing}
                testId="quiz-hand-out-confirm"
                onConfirm={() => {
                    if (!handing) {
                        return;
                    }

                    router.post(
                        handedOut([...target, handing.id]).url,
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                            onSuccess: () => setHanding(null),
                        },
                    );
                }}
            />
        </>
    );
}
