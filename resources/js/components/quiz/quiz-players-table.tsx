import { router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import DataTable from '@/components/data-table';
import type { PaginationMeta } from '@/components/list-pagination';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { formatDateTime } from '@/lib/format-date';
import { release } from '@/routes/tenants/events/quiz/players';
import type { QuizPlayerRow } from '@/types';

type Props = {
    target: [string, number];
    rows: QuizPlayerRow[];
    meta: PaginationMeta;
    onPageChange: (page: number) => void;
};

/**
 * Les billets qui jouent et leur telephone. Liberer un billet (telephone perdu ou vide) lui
 * permet de rejoindre le jeu depuis un autre telephone.
 */
export function QuizPlayersTable({ target, rows, meta, onPageChange }: Props) {
    const { t, locale } = useTranslation();
    const [releasing, setReleasing] = useState<QuizPlayerRow | null>(null);
    const [processing, setProcessing] = useState(false);

    const columns: ColumnDef<QuizPlayerRow>[] = [
        {
            id: 'player',
            header: t('quiz.winners.columns.player'),
            enableSorting: false,
            cell: ({ row }) => (
                <div className="space-y-0.5">
                    <p className="font-medium">{row.original.name}</p>
                    {row.original.reference ? (
                        <p className="text-muted-foreground font-mono text-xs">
                            {row.original.reference}
                        </p>
                    ) : null}
                </div>
            ),
        },
        {
            id: 'joined',
            header: t('quiz.winners.columns.joined'),
            enableSorting: false,
            cell: ({ row }) => formatDateTime(row.original.joinedAt, locale),
        },
        {
            id: 'device',
            header: t('quiz.winners.columns.device'),
            enableSorting: false,
            cell: ({ row }) =>
                row.original.bound ? (
                    <div className="flex items-center gap-2">
                        <StatusBadge tone="success">
                            {t('quiz.winners.bound')}
                        </StatusBadge>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setReleasing(row.original)}
                            data-test="quiz-release"
                        >
                            {t('quiz.winners.release')}
                        </Button>
                    </div>
                ) : (
                    <StatusBadge tone="info">
                        {t('quiz.winners.released')}
                    </StatusBadge>
                ),
        },
    ];

    return (
        <>
            <DataTable
                columns={columns}
                data={rows}
                meta={meta}
                onPageChange={onPageChange}
                rowTestId="quiz-player-row"
                emptyState={
                    <p className="text-muted-foreground text-sm">
                        {t('quiz.winners.players_empty')}
                    </p>
                }
            />

            <ConfirmActionDialog
                open={releasing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReleasing(null);
                    }
                }}
                title={t('quiz.winners.release_confirm.title')}
                description={t('quiz.winners.release_confirm.description', {
                    name: releasing?.name ?? '',
                })}
                confirmLabel={t('quiz.winners.release_confirm.confirm')}
                processing={processing}
                testId="quiz-release-confirm"
                onConfirm={() => {
                    if (!releasing) {
                        return;
                    }

                    router.post(
                        release([...target, releasing.id]).url,
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                            onSuccess: () => setReleasing(null),
                        },
                    );
                }}
            />
        </>
    );
}
