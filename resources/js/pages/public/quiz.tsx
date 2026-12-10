import { Head, router, usePage } from '@inertiajs/react';
import { MotionConfig, motion } from 'framer-motion';
import { PartyPopper, WifiOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BrandColorStyle } from '@/components/brand-color-style';
import { QuizAnswerRecap } from '@/components/quiz/quiz-answer-recap';
import { QuizConfetti } from '@/components/quiz/quiz-confetti';
import { QuizConviveSignature } from '@/components/quiz/quiz-convive-signature';
import { QuizCountdown } from '@/components/quiz/quiz-countdown';
import { QuizGuestMessage } from '@/components/quiz/quiz-guest-message';
import { QuizHistory } from '@/components/quiz/quiz-history';
import { QuizJoinPanel } from '@/components/quiz/quiz-join-panel';
import { QuizOptionPicker } from '@/components/quiz/quiz-option-picker';
import { QuizPodium } from '@/components/quiz/quiz-podium';
import { QuizQuestionHeader } from '@/components/quiz/quiz-question-header';
import { QuizRehearsalJoinPanel } from '@/components/quiz/quiz-rehearsal-join-panel';
import { QuizRehearsalRibbon } from '@/components/quiz/quiz-rehearsal-ribbon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Card, CardContent } from '@/components/ui/card';
import { useQuizChannel } from '@/hooks/use-quiz-channel';
import { useTranslation } from '@/hooks/use-translation';
import { remainingMs } from '@/lib/quiz-clock';
import { answer, join } from '@/routes/public/quiz';
import {
    answer as trialAnswer,
    join as trialJoin,
} from '@/routes/public/quiz/trial';
import type {
    QuizChannel,
    QuizHistory as QuizHistoryData,
    QuizLinkedTicket,
    QuizPlayerView,
    QuizRefusalReason,
    QuizRehearsalLink,
    QuizResult,
    QuizState,
} from '@/types';

type Props = {
    event: { name: string; colors: { primary: string; secondary: string } };
    tenant: { displayName: string; logoUrl: string | null };
    token: string;
    channel: QuizChannel;
    state: QuizState;
    player: QuizPlayerView | null;
    result: QuizResult | null;
    linkedTicket: QuizLinkedTicket | null;
    linkedCard: { code: string; name: string } | null;
    refusal: QuizRefusalReason | null;
    // Une fois le jeu termine seulement.
    history: QuizHistoryData | null;
    // La partie d'essai : son code remplace le billet, on la rejoint avec un prenom.
    rehearsal: QuizRehearsalLink | null;
};

type Live = { state: QuizState; receivedAt: number };

const reloadPlayer = () =>
    router.reload({ only: ['state', 'player', 'result', 'history'] });

/**
 * Le jeu de questions sur le telephone de l'invite (spec, « Cote invite ») : rejoindre, attendre,
 * repondre, lire son resultat. L'etat arrive par le canal en direct ; la page le relit au serveur
 * a chaque reconnexion, et demande le resultat personnel a la revelation, etale sur une seconde
 * pour ne pas faire repondre toute la salle au meme instant.
 */
export default function PublicQuiz({
    event,
    tenant,
    token,
    channel,
    state,
    player,
    result,
    linkedTicket,
    linkedCard,
    refusal,
    rehearsal,
    history,
}: Props) {
    const { t } = useTranslation();
    const { errors } = usePage().props;
    const [live, setLive] = useState<Live>(() => ({
        state,
        receivedAt: Date.now(),
    }));
    // Les choix envoyes depuis ce telephone, par question : le rappel les coche sans attendre le serveur.
    const [answered, setAnswered] = useState<Record<number, number[]>>({});
    const [processing, setProcessing] = useState(false);
    const [now, setNow] = useState(() => Date.now());

    // Un rechargement partiel apporte un etat plus frais que le dernier recu par le canal.
    useEffect(() => {
        setLive({ state, receivedAt: Date.now() });
    }, [state]);

    useEffect(() => {
        const interval = setInterval(() => setNow(Date.now()), 500);

        return () => clearInterval(interval);
    }, []);

    const { connected } = useQuizChannel(channel.name, {
        onState: (next) => {
            setLive({ state: next, receivedAt: Date.now() });

            // La fin du jeu : chacun va chercher ses resultats, etale sur deux secondes.
            if (player && next.phase === 'ended') {
                window.setTimeout(
                    () => router.reload({ only: ['history'] }),
                    Math.random() * 2000,
                );
            }

            if (
                player &&
                ['revealed', 'podium', 'ranking'].includes(next.phase)
            ) {
                window.setTimeout(
                    () => router.reload({ only: ['result'] }),
                    Math.random() * 1000,
                );
            }
        },
        onConnected: () => {
            if (player) {
                reloadPlayer();
            }
        },
    });

    const current = live.state;
    const question = current.question;
    const chosenOptionIds =
        question === null
            ? null
            : (answered[question.id] ??
              (state.question?.id === question.id
                  ? (player?.answeredOptionIds ?? null)
                  : null));
    const hasAnswered = chosenOptionIds !== null;
    const timeLeft =
        question?.closesAt && current.phase === 'open'
            ? remainingMs(
                  question.closesAt,
                  current.serverNow,
                  live.receivedAt,
                  now,
              )
            : 0;
    const questionResult =
        result !== null &&
        question !== null &&
        result.questionId === question.id
            ? result
            : null;

    const submit = (optionIds: number[]) => {
        if (!question) {
            return;
        }

        router.post(
            rehearsal
                ? trialAnswer.url([token, rehearsal.code])
                : answer.url(token),
            { question_id: question.id, option_ids: optionIds },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () =>
                    setAnswered((previous) => ({
                        ...previous,
                        [question.id]: optionIds,
                    })),
            },
        );
    };

    const body = () => {
        if (current.phase === 'ended') {
            return (
                <div className="space-y-6">
                    <QuizGuestMessage
                        test="quiz-ended"
                        text={t('quiz.guest.ended')}
                    />
                    {history ? (
                        <QuizHistory
                            history={history}
                            rehearsal={rehearsal !== null}
                        />
                    ) : null}
                </div>
            );
        }

        if (!player && rehearsal && !rehearsal.usesCards) {
            return (
                <QuizRehearsalJoinPanel
                    token={token}
                    code={rehearsal.code}
                    refusal={refusal}
                />
            );
        }

        if (!player) {
            return (
                <QuizJoinPanel
                    joinUrl={
                        rehearsal
                            ? trialJoin.url([token, rehearsal.code])
                            : join.url(token)
                    }
                    linkedTicket={linkedTicket}
                    linkedCard={linkedCard}
                    refusal={refusal}
                />
            );
        }

        if (question === null || current.phase === 'idle') {
            return (
                <QuizGuestMessage
                    test="quiz-waiting"
                    text={t('quiz.guest.waiting')}
                />
            );
        }

        // Apres la reponse, a la fin du temps et au resultat : la question reste lisible sous le
        // message, les choix de l'invite coches, la bonne reponse marquee une fois affichee a l'ecran.
        const recap = (
            <QuizAnswerRecap
                question={question}
                chosenOptionIds={chosenOptionIds}
                correctOptionIds={current.correctOptionIds}
            />
        );

        if (current.phase === 'open' || current.phase === 'closed') {
            const picking =
                !hasAnswered && current.phase === 'open' && timeLeft > 0;

            return (
                <div className="space-y-6">
                    {picking ? (
                        <QuizQuestionHeader question={question} />
                    ) : null}
                    {current.phase === 'open' && question.closesAt ? (
                        <QuizCountdown
                            closesAt={question.closesAt}
                            openedSeconds={question.durationSeconds}
                            serverNow={current.serverNow}
                            receivedAt={live.receivedAt}
                        />
                    ) : null}
                    {picking ? (
                        <QuizOptionPicker
                            key={question.id}
                            question={question}
                            processing={processing}
                            onSubmit={submit}
                        />
                    ) : (
                        <>
                            {hasAnswered ? (
                                <QuizGuestMessage
                                    test="quiz-answered"
                                    text={t('quiz.guest.answered')}
                                    help={t('quiz.guest.answered_help')}
                                />
                            ) : (
                                <QuizGuestMessage
                                    test="quiz-closed"
                                    text={t('quiz.guest.closed')}
                                />
                            )}
                            {recap}
                        </>
                    )}
                    {errors.answer ? (
                        <Alert
                            variant="destructive"
                            data-test="quiz-answer-error"
                        >
                            <AlertDescription>{errors.answer}</AlertDescription>
                        </Alert>
                    ) : null}
                </div>
            );
        }

        if (current.phase === 'podium' || current.phase === 'ranking') {
            return (
                <div className="space-y-6">
                    {standing()}
                    {current.podiums.map((podium) => (
                        <QuizPodium
                            key={podium.roundName ?? 'general'}
                            podium={podium}
                        />
                    ))}
                </div>
            );
        }

        return (
            <div className="space-y-6">
                {outcome()}
                {recap}
            </div>
        );
    };

    // Sa place au podium de la manche, ou au classement general.
    const standing = () => {
        if (!questionResult) {
            return null;
        }

        if (questionResult.rank !== null && questionResult.rank <= 3) {
            return (
                <Card
                    className="border-0 bg-[var(--brand-primary)] text-white"
                    data-test="quiz-won"
                >
                    <CardContent className="space-y-3 py-8 text-center">
                        <QuizConfetti />
                        <PartyPopper
                            className="mx-auto size-12"
                            aria-hidden="true"
                        />
                        <p className="text-2xl font-semibold">
                            {t('quiz.guest.podium_won')}
                        </p>
                        <p>
                            {rehearsal
                                ? t('quiz.rehearsal.guest.won_body')
                                : t('quiz.guest.won_body')}
                        </p>
                    </CardContent>
                </Card>
            );
        }

        return (
            <QuizGuestMessage
                test="quiz-standing"
                text={
                    questionResult.rank === null
                        ? t('quiz.guest.no_points')
                        : t('quiz.guest.your_place', {
                              rank: t('quiz.rank', {
                                  count: questionResult.rank,
                              }),
                              points: t('quiz.podium.points', {
                                  count: questionResult.points,
                              }),
                          })
                }
            />
        );
    };

    const outcome = () => {
        if (!questionResult) {
            return (
                <QuizGuestMessage
                    test="quiz-closed"
                    text={t('quiz.guest.closed')}
                />
            );
        }

        const total = t('quiz.guest.round_points', {
            points: t('quiz.podium.points', { count: questionResult.points }),
        });

        if (!questionResult.answered) {
            return (
                <QuizGuestMessage
                    test="quiz-not-answered"
                    text={t('quiz.guest.not_answered')}
                    help={total}
                />
            );
        }

        return questionResult.correct ? (
            <QuizGuestMessage
                test="quiz-correct"
                text={t('quiz.guest.correct')}
                help={total}
            />
        ) : (
            <QuizGuestMessage
                test="quiz-wrong"
                text={t('quiz.guest.wrong')}
                help={total}
            />
        );
    };

    return (
        <MotionConfig reducedMotion="user">
            <div className="bg-background flex min-h-screen flex-col items-center p-4">
                <BrandColorStyle colors={event.colors} />
                <Head title={t('quiz.guest.title')} />
                {rehearsal ? <QuizRehearsalRibbon /> : null}

                <main className="w-full max-w-md space-y-4 pt-2">
                    <header className="space-y-1 text-center">
                        {tenant.logoUrl ? (
                            <img
                                src={tenant.logoUrl}
                                alt={tenant.displayName}
                                className="mx-auto h-10 object-contain"
                            />
                        ) : null}
                        <h1 className="text-xl font-semibold">{event.name}</h1>
                        {player ? (
                            <p
                                className="text-muted-foreground text-sm"
                                data-test="quiz-playing-as"
                            >
                                {rehearsal
                                    ? t('quiz.rehearsal.guest.playing_as', {
                                          name: player.name,
                                      })
                                    : t('quiz.guest.playing_as', {
                                          name: player.name,
                                      })}
                            </p>
                        ) : null}
                    </header>

                    {!connected ? (
                        <Alert data-test="quiz-offline">
                            <WifiOff aria-hidden="true" />
                            <AlertDescription>
                                {t('quiz.guest.offline')}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {/* Un nouvel etat (question, reponse envoyee, resultat) entre en glissant. */}
                    <motion.div
                        key={`${question?.id ?? 'none'}-${current.phase}-${hasAnswered}`}
                        initial={{ opacity: 0, y: 16 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.25, ease: 'easeOut' }}
                    >
                        {body()}
                    </motion.div>
                </main>
                <QuizConviveSignature />
            </div>
        </MotionConfig>
    );
}
