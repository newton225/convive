import { motion, useReducedMotion } from 'framer-motion';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import type { QuizLiveQuestion } from '@/types';

type Props = {
    question: QuizLiveQuestion;
    children: ReactNode;
};

// Court : le temps de reponse court deja sur le serveur.
const IntroMs = 700;

/**
 * Le carton qui annonce une question sur l'ecran projete (decision du 2026-12-08), puis la question
 * qui monte en fondu. A monter avec une cle par question. Sans animation sous
 * `prefers-reduced-motion` : la question s'affiche aussitot.
 */
export function QuizQuestionIntro({ question, children }: Props) {
    const { t } = useTranslation();
    const reduceMotion = useReducedMotion();
    const [done, setDone] = useState(false);

    useEffect(() => {
        const timeout = window.setTimeout(() => setDone(true), IntroMs);

        return () => window.clearTimeout(timeout);
    }, []);

    if (!reduceMotion && !done) {
        return (
            <motion.div
                className="space-y-3 text-center"
                initial={{ opacity: 0, scale: 0.9 }}
                animate={{ opacity: 1, scale: 1 }}
                transition={{ duration: 0.3, ease: 'easeOut' }}
                data-test="quiz-question-intro"
            >
                <p className="text-3xl tracking-widest uppercase opacity-80">
                    {question.roundName}
                </p>
                <p className="text-7xl font-semibold">
                    {t('quiz.host.question', {
                        position: question.position,
                        total: question.total,
                    })}
                </p>
            </motion.div>
        );
    }

    return (
        <motion.div
            className="flex w-full flex-col items-center gap-10"
            initial={reduceMotion ? false : { opacity: 0, y: 24 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, ease: 'easeOut' }}
        >
            {children}
        </motion.div>
    );
}
