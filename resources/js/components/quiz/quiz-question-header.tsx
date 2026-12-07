import { useTranslation } from '@/hooks/use-translation';
import type { QuizLiveQuestion } from '@/types';

type Props = {
    question: QuizLiveQuestion;
};

/**
 * Le rang et l'enonce de la question ouverte, sur le telephone de l'invite.
 */
export function QuizQuestionHeader({ question }: Props) {
    const { t } = useTranslation();

    return (
        <div className="space-y-2">
            <p className="text-muted-foreground text-sm">
                {t('quiz.host.question', {
                    position: question.position,
                    total: question.total,
                })}
            </p>
            <h2 className="text-lg font-semibold" data-test="quiz-prompt">
                {question.prompt}
            </h2>
        </div>
    );
}
