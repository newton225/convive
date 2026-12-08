import { Check, CircleCheck, CircleX, X } from 'lucide-react';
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
 * La question et ses propositions, en lecture seule, sous le message du telephone et dans « Mes
 * resultats » : l'invite suit la partie apres avoir repondu. Ses choix sont coches ; une fois la reponse
 * revelee, la bonne est encadree en vert et un choix faux en rouge, des couleurs fixes quelle que soit la
 * marque. Une icone et un mot accompagnent chaque marque : la couleur seule ne suffit pas.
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
                    // Un choix faux ne se sait qu'une fois la reponse revelee.
                    const wrong =
                        chosen && correctOptionIds !== null && !correct;

                    return (
                        <li
                            key={option.id}
                            className={cn(
                                'flex min-h-12 items-center gap-3 rounded-lg border-2 px-4 py-2',
                                correct
                                    ? 'border-green-600 bg-green-600/15'
                                    : wrong
                                      ? 'border-red-600 bg-red-600/15'
                                      : 'border-border bg-card',
                                correctOptionIds !== null &&
                                    !correct &&
                                    !wrong &&
                                    'opacity-60',
                            )}
                            data-test={`quiz-recap-option-${option.label}`}
                            data-chosen={chosen ? 'true' : undefined}
                            data-correct={correct ? 'true' : undefined}
                            data-wrong={wrong ? 'true' : undefined}
                        >
                            <span
                                className={cn(
                                    'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                    wrong
                                        ? 'bg-red-600 text-white'
                                        : chosen && correct
                                          ? 'bg-green-600 text-white'
                                          : chosen
                                            ? 'bg-[var(--brand-primary)] text-white'
                                            : 'bg-muted',
                                )}
                            >
                                {wrong ? (
                                    <X className="size-4" aria-hidden="true" />
                                ) : chosen ? (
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
                                {wrong ? (
                                    <span className="flex items-center gap-1">
                                        <CircleX
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {t('quiz.guest.wrong_option')}
                                    </span>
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
