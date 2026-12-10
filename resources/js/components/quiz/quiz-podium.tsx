import { motion } from 'framer-motion';
import { Trophy } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { QuizPodiumData } from '@/types';

type Props = {
    podium: QuizPodiumData;
    size?: 'screen' | 'phone';
};

// Or, argent, bronze, sur un rond blanc pour rester lisibles sur toute couleur de marque.
const TrophyColors = ['text-amber-500', 'text-slate-400', 'text-amber-800'];

/**
 * Les trois premiers d'une manche, ou du jeu entier quand la manche est nulle. Le rang est ecrit : la
 * couleur de la medaille ne porte pas seule l'information.
 */
export function QuizPodium({ podium, size = 'phone' }: Props) {
    const { t } = useTranslation();
    const screen = size === 'screen';

    return (
        <section
            className={cn(
                'w-full rounded-2xl',
                screen ? 'bg-white/15 p-6' : 'bg-card p-4',
            )}
            data-test="quiz-podium-board"
        >
            <h2
                className={cn(
                    'flex items-center justify-center gap-2 text-center font-semibold',
                    screen ? 'text-3xl' : 'text-lg',
                )}
            >
                <Trophy
                    className={screen ? 'size-8' : 'size-5'}
                    aria-hidden="true"
                />
                {podium.roundName === null
                    ? t('quiz.podium.general')
                    : t('quiz.podium.round', { name: podium.roundName })}
            </h2>

            {podium.entries.length === 0 ? (
                <p className="mt-3 text-center opacity-80">
                    {t('quiz.podium.empty')}
                </p>
            ) : (
                <motion.ol
                    className="mt-4 space-y-2"
                    initial={{ opacity: 0, y: 16 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.35, ease: 'easeOut' }}
                >
                    {podium.entries.map((entry) => (
                        <li
                            key={entry.rank}
                            className={cn(
                                'flex items-center gap-3 rounded-lg px-4 py-3',
                                screen ? 'bg-black/20 text-3xl' : 'bg-muted',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex shrink-0 items-center justify-center rounded-full bg-white',
                                    screen ? 'size-14' : 'size-9',
                                )}
                            >
                                <Trophy
                                    className={cn(
                                        screen ? 'size-9' : 'size-5',
                                        TrophyColors[entry.rank - 1],
                                    )}
                                    aria-hidden="true"
                                />
                            </span>
                            <span className="font-semibold">
                                {t('quiz.rank', { count: entry.rank })}
                            </span>
                            <span className="min-w-0 flex-1 truncate font-semibold">
                                {entry.name}
                            </span>
                            {entry.tableNumber !== null ? (
                                <span className="text-sm opacity-80">
                                    {t('quiz.host.table', {
                                        number: entry.tableNumber,
                                    })}
                                </span>
                            ) : null}
                            <span className="tabular-nums">
                                {t('quiz.podium.points', {
                                    count: entry.points,
                                })}
                            </span>
                        </li>
                    ))}
                </motion.ol>
            )}
        </section>
    );
}
