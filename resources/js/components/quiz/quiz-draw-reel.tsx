import { motion, useReducedMotion } from 'framer-motion';
import { Trophy } from 'lucide-react';
import { useEffect, useState } from 'react';
import { QuizConfetti } from '@/components/quiz/quiz-confetti';
import { useTranslation } from '@/hooks/use-translation';
import type { QuizWinner } from '@/types';

type Props = {
    // Le gagnant est deja tire au serveur : le defilement n'est qu'une mise en scene.
    winner: QuizWinner;
    // Cle de l'animation : une nouvelle question rejoue le defilement.
    drawKey: number;
    // Moins de deux bonnes reponses : pas de suspense ni de mot « tirage ».
    eligibleCount: number | null;
};

const SuspenseMs = 2400;

/**
 * Le tirage au sort sur l'ecran projete. Le resultat est connu avant que l'animation ne commence ;
 * elle fait patienter la salle deux secondes puis devoile le gagnant, ou dit que personne n'a
 * trouve. Sans animation sous `prefers-reduced-motion`. Une seule bonne reponse : rien n'est tire,
 * le gagnant s'affiche aussitot comme la seule personne a avoir trouve.
 */
export function QuizDrawReel({ winner, drawKey, eligibleCount }: Props) {
    const { t } = useTranslation();
    const reduceMotion = useReducedMotion();
    const [revealedKey, setRevealedKey] = useState<number | null>(null);
    const alone = eligibleCount === 1;
    // Aucune bonne reponse ou une seule : rien n'est tire, le resultat s'affiche aussitot.
    const nothingToDraw = eligibleCount !== null && eligibleCount < 2;
    const revealed = reduceMotion || nothingToDraw || revealedKey === drawKey;

    useEffect(() => {
        if (reduceMotion || nothingToDraw) {
            return;
        }

        const timeout = window.setTimeout(
            () => setRevealedKey(drawKey),
            SuspenseMs,
        );

        return () => window.clearTimeout(timeout);
    }, [drawKey, reduceMotion, nothingToDraw]);

    if (!revealed) {
        return (
            <motion.p
                className="text-center text-5xl font-semibold"
                animate={{ opacity: [0.4, 1, 0.4] }}
                transition={{ duration: 0.6, repeat: Infinity }}
                data-test="quiz-drawing"
            >
                {t('quiz.host.drawing')}
            </motion.p>
        );
    }

    if (winner === null) {
        return (
            <p
                className="text-center text-4xl font-semibold"
                data-test="quiz-no-winner"
            >
                {t('quiz.host.no_winner')}
            </p>
        );
    }

    return (
        <motion.div
            className="space-y-4 text-center"
            initial={reduceMotion ? false : { opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.4, ease: 'easeOut' }}
            data-test="quiz-winner"
        >
            <QuizConfetti />
            <Trophy
                className="mx-auto size-16 text-[var(--brand-secondary)]"
                aria-hidden="true"
            />
            <p className="text-2xl tracking-widest uppercase opacity-80">
                {alone ? t('quiz.host.winner_alone') : t('quiz.host.winner')}
            </p>
            <p className="text-6xl font-semibold">{winner.name}</p>
            {winner.tableNumber !== null ? (
                <p className="text-3xl opacity-90">
                    {t('quiz.host.table', { number: winner.tableNumber })}
                </p>
            ) : null}
        </motion.div>
    );
}
