import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import DataTable from '@/components/data-table';
import type { PaginationMeta } from '@/components/list-pagination';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { handedOut } from '@/routes/tenants/events/quiz/awards';
import type { QuizAwardRow } from '@/types';

type Props = {
    target: [string, number];
    rows: QuizAwardRow[];
    meta: PaginationMeta;
    onPageChange: (page: number) => void;
};

/**
 * Les places des podiums, manche apres manche puis le general : qui a gagne, et si le lot a ete
 * remis apres verification de son billet.
 */
export function QuizAwardsTable({ target, rows, meta, onPageChange }: Props) {
    const { t } = useTranslation();
    const [handing, setHanding] = useState<QuizAwardRow | null>(null);
    const [processing, setProcessing] = useState(false);

    const columns: ColumnDef<QuizAwardRow>[] = [
        {
            id: 'round',
            header: t('quiz.winners.columns.round'),
            enableSorting: false,
            cell: ({ row }) =>
                row.original.roundName ?? t('quiz.podium.general'),
        },
        {
            id: 'rank',
            header: t('quiz.winners.columns.rank'),
            enableSorting: false,
            cell: ({ row }) => t('quiz.rank', { count: row.original.rank }),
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
                ) : null,
        },
        {
            id: 'points',
            header: t('quiz.winners.columns.points'),
            enableSorting: false,
            cell: ({ row }) => row.original.points,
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
                rowTestId="quiz-award-row"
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
