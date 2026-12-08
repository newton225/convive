import { Head, router } from '@inertiajs/react';
import { MotionConfig, motion } from 'framer-motion';
import { Eye, FlaskConical, Users, WifiOff } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { BrandColorStyle } from '@/components/brand-color-style';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import { QuizGuideDialog } from '@/components/quiz/quiz-guide-dialog';
import { QuizCountdown } from '@/components/quiz/quiz-countdown';
import { QuizDrawReel } from '@/components/quiz/quiz-draw-reel';
import {
    QuizHostControls,
    type QuizHostGesture,
} from '@/components/quiz/quiz-host-controls';
import { QuizQrDialog } from '@/components/quiz/quiz-qr-dialog';
import { QuizQuestionIntro } from '@/components/quiz/quiz-question-intro';
import { QuizRehearsalRibbon } from '@/components/quiz/quiz-rehearsal-ribbon';
import { Button } from '@/components/ui/button';
import { useQuizChannel } from '@/hooks/use-quiz-channel';
import { useTranslation } from '@/hooks/use-translation';
import { revealWaitMs } from '@/lib/quiz-reveal';
import { isHostShortcut } from '@/lib/quiz-shortcut';
import { needsStartConfirmation } from '@/lib/quiz-start';
import { cn } from '@/lib/utils';
import { quizMode } from '@/routes/tenants';
import {
    close,
    draw,
    end,
    openNext,
    reveal,
    winners,
} from '@/routes/tenants/events/quiz';
import * as rehearsalRoutes from '@/routes/tenants/events/quiz/rehearsal';
import type { QuizChannel, QuizState } from '@/types';

type Props = {
    tenant: { slug: string; displayName: string };
    event: {
        id: number;
        name: string;
        colors: { primary: string; secondary: string };
    };
    logoUrl: string | null;
    channel: QuizChannel;
    state: QuizState;
    joinUrl: string | null;
    joinQr: string | null;
    // La partie d'essai : memes ecran et gestes, sur ses propres routes.
    rehearsal: boolean;
    rehearsalSource: 'real' | 'demo' | null;
    canOpenGameMode: boolean;
};

type Live = { state: QuizState; receivedAt: number };

const gestures = { openNext, close, reveal, draw, end };
const rehearsalGestures = {
    openNext: rehearsalRoutes.openNext,
    close: rehearsalRoutes.close,
    reveal: rehearsalRoutes.reveal,
    draw: rehearsalRoutes.draw,
    end: rehearsalRoutes.end,
};

/**
 * L'ecran projete du jeu de questions (spec, « Animation »), aux couleurs de l'organisation : c'est
 * ce que voit la salle. L'animateur le pilote depuis la barre de commandes ou au clavier (espace :
 * geste suivant, R : reponse, T : tirage, Q : QR code en grand, H : masquer la barre). Recharge en pleine partie, il
 * reprend la phase et la question courantes depuis le serveur.
 */
export default function QuizHost({
    tenant,
    event,
    logoUrl,
    channel,
    state,
    joinUrl,
    joinQr,
    rehearsal,
    rehearsalSource,
    canOpenGameMode,
}: Props) {
    const { t } = useTranslation();
    const target: [string, number] = [tenant.slug, event.id];
    const [live, setLive] = useState<Live>(() => ({
        state,
        receivedAt: Date.now(),
    }));
    const [answerCount, setAnswerCount] = useState(state.answerCount);
    const [playerCount, setPlayerCount] = useState(state.playerCount);
    const [controlsVisible, setControlsVisible] = useState(true);
    const [qrOpen, setQrOpen] = useState(false);
    const [confirmStart, setConfirmStart] = useState(false);
    // L'adresse visee quand l'animateur veut sortir d'un jeu fini mais pas termine.
    const [leavingTo, setLeavingTo] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        setLive({ state, receivedAt: Date.now() });
        setAnswerCount(state.answerCount);
        setPlayerCount(state.playerCount);
    }, [state]);

    const { connected } = useQuizChannel(channel.name, {
        onState: (next) => {
            setLive({ state: next, receivedAt: Date.now() });
            setAnswerCount(next.answerCount);
            setPlayerCount(next.playerCount);
        },
        onPlayers: setPlayerCount,
        onAnswers: (questionId, count) => {
            if (questionId === live.state.question?.id) {
                setAnswerCount(count);
            }
        },
        onConnected: () => router.reload({ only: ['state'] }),
    });

    const current = live.state;
    const question = current.question;
    const canShowQr =
        joinQr !== null &&
        current.phase !== 'open' &&
        current.phase !== 'ended';

    const play = useCallback(
        (gesture: QuizHostGesture) => {
            router.post(
                (rehearsal ? rehearsalGestures : gestures)[gesture](target).url,
                {},
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['state'],
                    onStart: () => setProcessing(true),
                    onFinish: () => setProcessing(false),
                },
            );
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [tenant.slug, event.id, rehearsal],
    );

    // Tant que le serveur accepte des reponses, « Afficher la reponse » attend et le montre.
    const [now, setNow] = useState(() => Date.now());
    const waitingForReveal =
        current.phase === 'open' || current.phase === 'closed';

    useEffect(() => {
        if (!waitingForReveal) {
            return;
        }

        setNow(Date.now());
        const interval = setInterval(() => setNow(Date.now()), 250);

        return () => clearInterval(interval);
    }, [waitingForReveal, live.receivedAt]);

    const revealWait =
        waitingForReveal && question?.closesAt
            ? Math.ceil(
                  revealWaitMs(
                      question.closesAt,
                      current.serverNow,
                      live.receivedAt,
                      now,
                  ) / 1000,
              )
            : 0;

    // Toutes les questions jouees et le dernier gagnant designe, mais le jeu pas termine : les invites
    // n'ont pas encore leurs resultats.
    const finishedNotEnded =
        current.phase === 'drawn' && current.remaining === 0;

    // Fermer ou recharger la page : le navigateur n'autorise que son propre message.
    useEffect(() => {
        if (!finishedNotEnded) {
            return;
        }

        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [finishedNotEnded]);

    const endAndLeave = () => {
        const url = leavingTo;

        if (url === null) {
            return;
        }

        router.post(
            (rehearsal ? rehearsalGestures : gestures).end(target).url,
            {},
            {
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setLeavingTo(null);
                    router.visit(url);
                },
            },
        );
    };

    // Bouton et barre d'espace passent par ici : la premiere question du vrai jeu se confirme.
    const requestGesture = useCallback(
        (gesture: QuizHostGesture) => {
            // Touche R ou espace trop tot : le serveur refuserait, le bouton montre deja l'attente.
            if (gesture === 'reveal' && revealWait > 0) {
                return;
            }

            if (needsStartConfirmation(gesture, current.phase, rehearsal)) {
                setConfirmStart(true);

                return;
            }

            play(gesture);
        },
        [current.phase, rehearsal, play, revealWait],
    );

    useEffect(() => {
        const onKey = (keyEvent: KeyboardEvent) => {
            const element = keyEvent.target;

            if (!isHostShortcut(keyEvent)) {
                return;
            }

            // Q ferme aussi le QR agrandi : avant le garde qui ignore les touches sous une fenetre.
            if (keyEvent.key.toLowerCase() === 'q' && qrOpen) {
                setQrOpen(false);

                return;
            }

            if (
                processing ||
                (element instanceof HTMLElement &&
                    (element.isContentEditable ||
                        ['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON'].includes(
                            element.tagName,
                        ))) ||
                document.querySelector('[role="dialog"]')
            ) {
                return;
            }

            const key = keyEvent.key.toLowerCase();
            const next: Partial<Record<QuizState['phase'], QuizHostGesture>> = {
                idle: 'openNext',
                open: 'close',
                closed: 'reveal',
                revealed: 'draw',
                drawn: 'openNext',
            };

            if (key === ' ') {
                const gesture = next[current.phase];

                if (
                    gesture &&
                    !(gesture === 'openNext' && current.remaining === 0)
                ) {
                    keyEvent.preventDefault();
                    requestGesture(gesture);
                }
            } else if (key === 'r') {
                requestGesture('reveal');
            } else if (key === 't') {
                play('draw');
            } else if (key === 'q' && canShowQr) {
                setQrOpen(true);
            } else if (key === 'h') {
                setControlsVisible((visible) => !visible);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [
        current.phase,
        current.remaining,
        play,
        requestGesture,
        processing,
        qrOpen,
        canShowQr,
    ]);

    const revealed = current.correctOptionIds !== null;

    return (
        <MotionConfig reducedMotion="user">
            <div
                className="flex min-h-screen flex-col bg-[var(--brand-primary)] p-8 text-white"
                data-test="quiz-host"
            >
                <BrandColorStyle colors={event.colors} />
                <Head title={t('quiz.host.title')} />

                {rehearsal ? <QuizRehearsalRibbon size="screen" /> : null}

                <header
                    // Le ruban occupe le coin : l'en-tete s'en ecarte.
                    className={cn(
                        'flex items-center gap-4',
                        rehearsal && 'pl-32',
                    )}
                >
                    {logoUrl ? (
                        <img
                            src={logoUrl}
                            alt={tenant.displayName}
                            className="h-14 rounded bg-white/90 object-contain p-1"
                        />
                    ) : null}
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-2xl font-semibold">
                            {event.name}
                        </p>
                        {rehearsal ? (
                            <p
                                className="flex items-center gap-2 text-lg font-semibold"
                                data-test="quiz-host-rehearsal"
                            >
                                <FlaskConical
                                    className="size-5"
                                    aria-hidden="true"
                                />
                                {t(
                                    rehearsalSource === 'real'
                                        ? 'quiz.rehearsal.banner_real'
                                        : 'quiz.rehearsal.banner',
                                )}
                            </p>
                        ) : null}
                        {question ? (
                            <p className="text-lg opacity-80">
                                {t('quiz.host.round', {
                                    position: question.roundPosition,
                                    name: question.roundName,
                                })}
                                {' · '}
                                {t('quiz.host.question', {
                                    position: question.position,
                                    total: question.total,
                                })}
                            </p>
                        ) : null}
                    </div>
                    {current.phase !== 'idle' && current.phase !== 'ended' ? (
                        <p
                            className="flex items-center gap-2 rounded bg-black/30 px-3 py-2 text-2xl tabular-nums"
                            data-test="quiz-host-players"
                        >
                            <Users className="size-6" aria-hidden="true" />
                            <span className="sr-only">
                                {t('quiz.host.players_label')}
                            </span>
                            {playerCount}
                        </p>
                    ) : null}
                    {!connected ? (
                        <p
                            className="flex items-center gap-2 rounded bg-black/40 px-3 py-2"
                            data-test="quiz-host-offline"
                        >
                            <WifiOff className="size-5" aria-hidden="true" />
                            {t('quiz.host.connection_lost')}
                        </p>
                    ) : null}
                    {joinQr &&
                    current.phase !== 'idle' &&
                    current.phase !== 'ended' ? (
                        <img
                            src={joinQr}
                            alt={t('quiz.host.scan_to_play')}
                            className="size-56 shrink-0 rounded bg-white p-1"
                        />
                    ) : null}
                </header>

                <main className="flex flex-1 flex-col items-center justify-center gap-10 py-8">
                    {current.phase === 'ended' ? (
                        <p
                            className="text-6xl font-semibold"
                            data-test="quiz-host-ended"
                        >
                            {t('quiz.host.ended')}
                        </p>
                    ) : current.phase === 'idle' || question === null ? (
                        <div
                            className="flex flex-col items-center gap-6 text-center"
                            data-test="quiz-host-waiting"
                        >
                            <p className="text-5xl font-semibold">
                                {t('quiz.host.waiting')}
                            </p>
                            <p
                                className="flex items-center gap-3 text-4xl font-semibold"
                                data-test="quiz-host-joined"
                            >
                                <Users className="size-9" aria-hidden="true" />
                                {t('quiz.host.players_joined', {
                                    count: playerCount,
                                })}
                            </p>
                            {joinQr ? (
                                <>
                                    <img
                                        src={joinQr}
                                        alt={t('quiz.host.scan_to_play')}
                                        className="size-72 rounded-lg bg-white p-2"
                                    />
                                    <p className="text-3xl font-semibold">
                                        {t('quiz.host.scan_to_play')}
                                    </p>
                                    <p className="max-w-2xl text-xl opacity-90">
                                        {t('quiz.host.scan_help')}
                                    </p>
                                    {joinUrl ? (
                                        <p className="text-lg opacity-70">
                                            {joinUrl}
                                        </p>
                                    ) : null}
                                </>
                            ) : null}
                        </div>
                    ) : (
                        <QuizQuestionIntro
                            key={question.id}
                            question={question}
                        >
                            <h1
                                className="max-w-5xl text-center text-5xl leading-tight font-semibold"
                                data-test="quiz-host-prompt"
                            >
                                {question.prompt}
                            </h1>

                            {current.phase === 'drawn' ? (
                                <QuizDrawReel
                                    winner={current.winner}
                                    eligibleCount={current.eligibleCount}
                                    drawKey={question.id}
                                />
                            ) : (
                                <>
                                    <div className="grid w-full max-w-5xl grid-cols-[repeat(auto-fit,minmax(min(100%,24rem),1fr))] gap-4">
                                        {question.options.map(
                                            (option, index) => {
                                                const isCorrect =
                                                    revealed &&
                                                    (
                                                        current.correctOptionIds ??
                                                        []
                                                    ).includes(option.id);

                                                return (
                                                    <motion.div
                                                        key={option.id}
                                                        initial={{
                                                            opacity: 0,
                                                            y: 12,
                                                        }}
                                                        animate={{
                                                            opacity:
                                                                revealed &&
                                                                !isCorrect
                                                                    ? 0.4
                                                                    : 1,
                                                            y: 0,
                                                            scale: isCorrect
                                                                ? 1.04
                                                                : 1,
                                                        }}
                                                        transition={{
                                                            duration: 0.3,
                                                            delay: revealed
                                                                ? 0
                                                                : index * 0.07,
                                                        }}
                                                        className={cn(
                                                            'flex items-center gap-4 rounded-xl px-6 py-5 text-3xl',
                                                            isCorrect
                                                                ? 'bg-white text-[var(--brand-primary)]'
                                                                : 'bg-white/15',
                                                        )}
                                                        data-test={`quiz-host-option-${option.label}`}
                                                        data-correct={
                                                            isCorrect
                                                                ? 'true'
                                                                : undefined
                                                        }
                                                    >
                                                        <span className="font-semibold">
                                                            {option.label.slice(
                                                                0,
                                                                1,
                                                            )}
                                                        </span>
                                                        <span>
                                                            {option.text}
                                                        </span>
                                                    </motion.div>
                                                );
                                            },
                                        )}
                                    </div>

                                    <div className="w-full max-w-md">
                                        {current.phase === 'open' &&
                                        question.closesAt ? (
                                            <QuizCountdown
                                                closesAt={question.closesAt}
                                                openedSeconds={
                                                    question.durationSeconds
                                                }
                                                serverNow={current.serverNow}
                                                receivedAt={live.receivedAt}
                                                size="screen"
                                            />
                                        ) : null}
                                        <p
                                            className="mt-4 text-center text-2xl"
                                            data-test="quiz-host-count"
                                        >
                                            {revealed
                                                ? t('quiz.host.correct_count', {
                                                      count:
                                                          current.correctCount ??
                                                          0,
                                                  })
                                                : t('quiz.host.answers_of', {
                                                      count: answerCount,
                                                      players: playerCount,
                                                  })}
                                        </p>
                                    </div>
                                </>
                            )}
                        </QuizQuestionIntro>
                    )}
                    {finishedNotEnded ? (
                        <p
                            className="max-w-3xl rounded-xl bg-white px-6 py-4 text-center text-2xl font-semibold text-[var(--brand-primary)]"
                            data-test="quiz-host-finish"
                        >
                            {t('quiz.host.finish_prompt')}
                        </p>
                    ) : null}
                </main>

                {joinQr ? (
                    // Une question qui s'ouvre referme le QR agrandi.
                    <QuizQrDialog
                        open={qrOpen && canShowQr}
                        onOpenChange={setQrOpen}
                        qr={joinQr}
                        url={joinUrl}
                    />
                ) : null}

                <ConfirmActionDialog
                    open={leavingTo !== null}
                    onOpenChange={(open) => (open ? null : setLeavingTo(null))}
                    title={t('quiz.host.leave_confirm.title')}
                    description={t('quiz.host.leave_confirm.description')}
                    confirmLabel={t('quiz.host.leave_confirm.confirm')}
                    cancelLabel={t('quiz.host.leave_confirm.stay')}
                    processing={processing}
                    testId="quiz-leave-confirm"
                    onConfirm={endAndLeave}
                />

                <ConfirmActionDialog
                    open={confirmStart}
                    onOpenChange={setConfirmStart}
                    title={t('quiz.host.start_confirm.title')}
                    description={t('quiz.host.start_confirm.description', {
                        event: event.name,
                        count: current.remaining,
                    })}
                    confirmLabel={t('quiz.host.start_confirm.confirm')}
                    processing={processing}
                    testId="quiz-start-confirm"
                    onConfirm={() => {
                        setConfirmStart(false);
                        play('openNext');
                    }}
                />

                {controlsVisible ? (
                    <footer className="space-y-2">
                        <QuizHostControls
                            phase={current.phase}
                            remaining={current.remaining}
                            correctCount={current.correctCount}
                            revealWait={revealWait}
                            processing={processing}
                            winnersUrl={rehearsal ? null : winners(target).url}
                            gameModeUrl={
                                canOpenGameMode
                                    ? quizMode(tenant.slug).url
                                    : null
                            }
                            canShowQr={canShowQr}
                            onShowQr={() => setQrOpen(true)}
                            onGesture={requestGesture}
                            onHide={() => setControlsVisible(false)}
                            onLeave={
                                finishedNotEnded ? setLeavingTo : undefined
                            }
                        />
                        <div className="flex flex-wrap items-center gap-3">
                            <p className="text-sm opacity-70">
                                {t('quiz.host.shortcuts')}
                            </p>
                            <QuizGuideDialog variant="secondary" />
                        </div>
                    </footer>
                ) : (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="fixed right-4 bottom-4 text-white/40 hover:text-white"
                        aria-label={t('quiz.host.show_controls')}
                        onClick={() => setControlsVisible(true)}
                        data-test="quiz-show-controls"
                    >
                        <Eye aria-hidden="true" />
                    </Button>
                )}
            </div>
        </MotionConfig>
    );
}
