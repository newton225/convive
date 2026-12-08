import { motion, useReducedMotion } from 'framer-motion';
import { useEffect, useState } from 'react';
import { Progress } from '@/components/ui/progress';
import { remainingMs } from '@/lib/quiz-clock';
import { cn } from '@/lib/utils';

type Props = {
    closesAt: string;
    openedSeconds: number;
    serverNow: string;
    // Heure locale (ms) a laquelle l'etat est arrive, pour retirer le decalage d'horloge.
    receivedAt: number;
    size?: 'screen' | 'phone';
};

/**
 * Le compte a rebours d'une question, element propre au metier : le meme instant sur l'ecran
 * projete et sur chaque telephone, puisqu'il se calcule sur l'heure du serveur.
 */
export function QuizCountdown({
    closesAt,
    openedSeconds,
    serverNow,
    receivedAt,
    size = 'phone',
}: Props) {
    const reduceMotion = useReducedMotion();
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const interval = setInterval(() => setNow(Date.now()), 250);

        return () => clearInterval(interval);
    }, []);

    const left = remainingMs(closesAt, serverNow, receivedAt, now);
    const seconds = Math.ceil(left / 1000);
    const share = openedSeconds > 0 ? (left / (openedSeconds * 1000)) * 100 : 0;

    return (
        <div className="space-y-2" data-test="quiz-countdown">
            <motion.p
                // Une pulsation par seconde dans les cinq dernieres : la cle la rejoue.
                key={seconds <= 5 ? seconds : 'calm'}
                className={cn(
                    'text-center font-semibold tabular-nums',
                    size === 'screen' ? 'text-7xl' : 'text-4xl',
                    seconds <= 5 && 'text-destructive',
                )}
                initial={
                    reduceMotion || seconds > 5 || seconds === 0
                        ? false
                        : { scale: 1.35 }
                }
                animate={{ scale: 1 }}
                transition={{ duration: 0.35, ease: 'easeOut' }}
                aria-live={seconds <= 5 ? 'polite' : 'off'}
            >
                {seconds}
            </motion.p>
            <Progress value={Math.min(100, share)} aria-hidden="true" />
        </div>
    );
}
