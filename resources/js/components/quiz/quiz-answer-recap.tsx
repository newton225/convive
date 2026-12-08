import { Check, CircleCheck } from 'lucide-react';
import { QuizQuestionHeader } from '@/components/quiz/quiz-question-header';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { QuizLiveQuestion } from '@/types';

type Props = {
    question: QuizLiveQuestion;
    // Ce que l'invite a envoye, null s'il n'a pas repondu.
    chosenOptionIds: number[] | null;
    // Null tant que la reponse n'est pas affichee a l'ecran : rien ne la devoile avant.
    correctOptionIds: number[] | null;
};

/**
 * La question et ses propositions, en lecture seule, sous le message du telephone : l'invite suit la
 * partie apres avoir repondu. Ses choix sont coches ; les bonnes reponses ne sont marquees qu'une fois
 * revelees. Un mot accompagne chaque marque, la couleur seule ne suffit pas.
 */
export function QuizAnswerRecap({
    question,
    chosenOptionIds,
    correctOptionIds,
}: Props) {
    const { t } = useTranslation();

    return (
        <div className="space-y-4" data-test="quiz-recap">
            <QuizQuestionHeader question={question} />
            <ul className="grid gap-2">
                {question.options.map((option) => {
                    const chosen =
                        chosenOptionIds?.includes(option.id) ?? false;
                    const correct =
                        correctOptionIds?.includes(option.id) ?? false;

                    return (
                        <li
                            key={option.id}
                            className={cn(
                                'flex min-h-12 items-center gap-3 rounded-lg border-2 px-4 py-2',
                                correct
                                    ? 'border-[var(--brand-primary)] bg-[var(--brand-primary)]/10'
                                    : 'border-border bg-card',
                                correctOptionIds !== null &&
                                    !correct &&
                                    'opacity-60',
                            )}
                            data-test={`quiz-recap-option-${option.label}`}
                            data-chosen={chosen ? 'true' : undefined}
                            data-correct={correct ? 'true' : undefined}
                        >
                            <span
                                className={cn(
                                    'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                    chosen
                                        ? 'bg-[var(--brand-primary)] text-white'
                                        : 'bg-muted',
                                )}
                            >
                                {chosen ? (
                                    <Check
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    option.label.slice(0, 1)
                                )}
                            </span>
                            <span className="min-w-0 flex-1">
                                {option.text}
                            </span>
                            <span className="flex flex-col items-end gap-0.5 text-xs font-medium">
                                {chosen ? (
                                    <span>{t('quiz.guest.your_choice')}</span>
                                ) : null}
                                {correct ? (
                                    <span className="flex items-center gap-1">
                                        <CircleCheck
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {t('quiz.guest.correct_option')}
                                    </span>
                                ) : null}
                            </span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
