import { PartyPopper } from 'lucide-react';
import { QuizAnswerRecap } from '@/components/quiz/quiz-answer-recap';
import { QuizPodium } from '@/components/quiz/quiz-podium';
import { Card, CardContent } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import type { QuizHistory as History } from '@/types';

type Props = {
    history: History;
    rehearsal: boolean;
};

/**
 * « Mes resultats », une fois le jeu termine : sa place a chaque manche et au general, les podiums,
 * puis chaque question avec son choix et la bonne reponse.
 */
export function QuizHistory({ history, rehearsal }: Props) {
    const { t } = useTranslation();
    const onPodium = history.standings.some(
        (standing) => standing.rank !== null && standing.rank <= 3,
    );

    return (
        <div className="space-y-6" data-test="quiz-history">
            {onPodium ? (
                <Card className="border-0 bg-[var(--brand-primary)] text-white">
                    <CardContent className="space-y-2 py-6 text-center">
                        <PartyPopper
                            className="mx-auto size-10"
                            aria-hidden="true"
                        />
                        <p className="text-xl font-semibold">
                            {t('quiz.guest.podium_won')}
                        </p>
                        <p>
                            {rehearsal
                                ? t('quiz.rehearsal.guest.won_body')
                                : t('quiz.guest.won_body')}
                        </p>
                    </CardContent>
                </Card>
            ) : null}

            <ul className="space-y-1 text-sm" data-test="quiz-history-places">
                {history.standings.map((standing) => (
                    <li
                        key={standing.roundName ?? 'general'}
                        className="flex justify-between gap-3"
                    >
                        <span>
                            {standing.roundName ?? t('quiz.podium.general')}
                        </span>
                        <span className="font-medium">
                            {standing.rank === null
                                ? t('quiz.guest.unranked')
                                : `${t('quiz.rank', { count: standing.rank })} · ${t('quiz.podium.points', { count: standing.points })}`}
                        </span>
                    </li>
                ))}
            </ul>

            {history.podiums.map((podium) => (
                <QuizPodium
                    key={podium.roundName ?? 'general'}
                    podium={podium}
                />
            ))}

            {history.questions.length > 0 ? (
                <h2 className="text-lg font-semibold">
                    {t('quiz.guest.history.title')}
                </h2>
            ) : null}

            {history.questions.map((entry) => (
                <section key={entry.question.id} className="space-y-2">
                    <QuizAnswerRecap
                        question={entry.question}
                        chosenOptionIds={entry.chosenOptionIds}
                        correctOptionIds={entry.correctOptionIds}
                    />
                    <p className="text-sm font-medium">
                        {!entry.answered
                            ? t('quiz.guest.not_answered')
                            : entry.correct
                              ? t('quiz.guest.correct')
                              : t('quiz.guest.wrong')}
                    </p>
                    {/* La bonne reponse rappelee en clair sous une reponse fausse ou absente. */}
                    {entry.correct ? null : (
                        <p className="text-sm" data-test="quiz-history-answer">
                            {t('quiz.guest.history.answer', {
                                answer: entry.question.options
                                    .filter((option) =>
                                        entry.correctOptionIds.includes(
                                            option.id,
                                        ),
                                    )
                                    .map((option) =>
                                        entry.question.type === 'true_false'
                                            ? option.text
                                            : `${option.label}. ${option.text}`,
                                    )
                                    .join(' ; '),
                            })}
                        </p>
                    )}
                </section>
            ))}
        </div>
    );
}
