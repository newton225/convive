import { motion, useReducedMotion } from 'framer-motion';

const Pieces = 40;

const Colors = [
    'var(--brand-secondary)',
    '#ffffff',
    'var(--brand-primary)',
    '#f4c95d',
];

/**
 * Une pluie de confettis breve pour un gagnant. Positions derivees du rang, sans hasard au rendu.
 * Decorative : cachee aux lecteurs d'ecran, absente sous `prefers-reduced-motion`.
 */
export function QuizConfetti() {
    const reduceMotion = useReducedMotion();

    if (reduceMotion) {
        return null;
    }

    return (
        <div
            className="pointer-events-none fixed inset-0 z-50 overflow-hidden"
            aria-hidden="true"
            data-test="quiz-confetti"
        >
            {Array.from({ length: Pieces }, (_, index) => (
                <motion.span
                    key={index}
                    className="absolute top-0 block h-3 w-2 rounded-sm"
                    style={{
                        left: `${(index * 37) % 100}%`,
                        backgroundColor: Colors[index % Colors.length],
                    }}
                    initial={{ opacity: 1, y: '-5vh', rotate: 0 }}
                    animate={{
                        opacity: [1, 1, 0],
                        y: '100vh',
                        rotate: (index % 2 === 0 ? 1 : -1) * 360,
                    }}
                    transition={{
                        duration: 2.2 + (index % 5) * 0.25,
                        delay: (index % 8) * 0.08,
                        ease: 'easeIn',
                    }}
                />
            ))}
        </div>
    );
}
