import { Head } from '@inertiajs/react';
import { Search } from 'lucide-react';
import Heading from '@/components/heading';
import type { PaginationMeta } from '@/components/list-pagination';
import { QuizAwardsTable } from '@/components/quiz/quiz-awards-table';
import { QuizPlayersTable } from '@/components/quiz/quiz-players-table';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useServerList } from '@/hooks/use-server-list';
import { translate, useTranslation } from '@/hooks/use-translation';
import { index as eventsIndex } from '@/routes/tenants/events';
import { show as quizShow, winners } from '@/routes/tenants/events/quiz';
import type {
    QuizAwardRow,
    QuizPlayerRow,
    QuizWinnersTab,
    Translations,
} from '@/types';

type Props = {
    tenant: { slug: string };
    event: { id: number; name: string };
    // La page affichee seulement, de l'onglet choisi : la liste est paginee par le serveur.
    awards: QuizAwardRow[] | null;
    players: QuizPlayerRow[] | null;
    meta: PaginationMeta;
    filters: { tab: QuizWinnersTab; search: string | null };
};

const Tabs: QuizWinnersTab[] = ['winners', 'players'];

/**
 * Les gagnants du jeu de questions et les telephones des joueurs (spec, « Gagnants ») : l'equipe y
 * verifie le billet avant de remettre un lot, et libere un billet dont le telephone est perdu.
 */
export default function QuizWinners({
    tenant,
    event,
    awards,
    players,
    meta,
    filters,
}: Props) {
    const { t } = useTranslation();
    const target: [string, number] = [tenant.slug, event.id];
    const { search, setSearch, visit } = useServerList({
        url: winners(target).url,
        filters: { search: filters.search, tab: filters.tab },
        neutral: null,
    });

    return (
        <>
            <Head title={t('quiz.winners.title')} />

            <div className="flex flex-col space-y-6">
                <Heading
                    variant="small"
                    title={t('quiz.winners.title')}
                    description={`${event.name} · ${t('quiz.winners.description')}`}
                />

                <div className="flex flex-wrap items-center gap-3">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={filters.tab}
                        onValueChange={(tab) => {
                            if (tab) {
                                visit({ filter: { tab } });
                            }
                        }}
                        data-test="quiz-winners-tabs"
                    >
                        {Tabs.map((tab) => (
                            <ToggleGroupItem
                                key={tab}
                                value={tab}
                                data-test={`quiz-winners-tab-${tab}`}
                            >
                                {t(`quiz.winners.tab_${tab}`)}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>

                    <div className="relative min-w-56 flex-1 sm:max-w-sm">
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                        <Input
                            type="search"
                            value={search}
                            onChange={(inputEvent) =>
                                setSearch(inputEvent.target.value)
                            }
                            placeholder={t('quiz.winners.search')}
                            aria-label={t('quiz.winners.search')}
                            className="pl-8"
                            data-test="quiz-winners-search"
                        />
                    </div>
                </div>

                {awards !== null ? (
                    <QuizAwardsTable
                        target={target}
                        rows={awards}
                        meta={meta}
                        onPageChange={(page) => visit({ page })}
                    />
                ) : (
                    <QuizPlayersTable
                        target={target}
                        rows={players ?? []}
                        meta={meta}
                        onPageChange={(page) => visit({ page })}
                    />
                )}
            </div>
        </>
    );
}

QuizWinners.layout = (props: {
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
            href: quizShow([props.tenant.slug, props.event.id]),
        },
        {
            title: translate(props.translations, 'quiz.winners.title'),
            href: winners([props.tenant.slug, props.event.id]),
        },
    ],
});
