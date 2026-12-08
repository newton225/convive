import { PartyPopper } from 'lucide-react';
import { QuizAnswerRecap } from '@/components/quiz/quiz-answer-recap';
import { Card, CardContent } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import type { QuizHistory as History } from '@/types';

type Props = {
    history: History;
    rehearsal: boolean;
};

/**
 * « Mes resultats », une fois le jeu termine (decision du 2026-12-08) : d'abord les gains et quoi
 * faire, puis chaque question avec le choix de l'invite et la bonne reponse.
 */
export function QuizHistory({ history, rehearsal }: Props) {
    const { t } = useTranslation();

    return (
        <div className="space-y-6" data-test="quiz-history">
            {history.wins.length > 0 ? (
                <Card className="border-0 bg-[var(--brand-primary)] text-white">
                    <CardContent className="space-y-2 py-6 text-center">
                        <PartyPopper
                            className="mx-auto size-10"
                            aria-hidden="true"
                        />
                        <p className="text-xl font-semibold">
                            {t('quiz.guest.history.won', {
                                count: history.wins.length,
                                questions: history.wins.join(', '),
                            })}
                        </p>
                        <p>
                            {rehearsal
                                ? t('quiz.rehearsal.guest.won_body')
                                : t('quiz.guest.won_body')}
                        </p>
                    </CardContent>
                </Card>
            ) : (
                <p className="text-muted-foreground text-center text-sm">
                    {t('quiz.guest.history.no_win')}
                </p>
            )}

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
                        {entry.won
                            ? t('quiz.guest.history.result_won')
                            : !entry.answered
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
