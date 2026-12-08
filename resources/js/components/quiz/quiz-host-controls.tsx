import { Link } from '@inertiajs/react';
import {
    EyeOff,
    Gamepad2,
    Maximize,
    MoreHorizontal,
    QrCode,
    SkipForward,
    Trophy,
    Eye,
    Square,
    Timer,
    Shuffle,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';
import type { QuizPhaseValue } from '@/types';

export type QuizHostGesture = 'openNext' | 'close' | 'reveal' | 'draw' | 'end';

type Props = {
    phase: QuizPhaseValue;
    remaining: number;
    // Bonnes reponses affichees : aucune, le bouton continue ; une seule, il designe le gagnant ;
    // plusieurs, il tire au sort.
    correctCount: number | null;
    processing: boolean;
    // Secondes avant que la reponse puisse s'afficher : le bouton attend et les compte.
    revealWait: number;
    // Absent dans une partie d'essai : ses tirages ne remettent aucun lot.
    winnersUrl: string | null;
    // Absent pour qui repete un essai sans avoir le droit d'animer.
    gameModeUrl: string | null;
    // Agrandir le QR code, entre deux questions seulement : il couvrirait la question ouverte.
    canShowQr: boolean;
    onShowQr: () => void;
    onGesture: (gesture: QuizHostGesture) => void;
    onHide: () => void;
    // Jeu fini mais pas termine : la sortie passe par une confirmation au lieu de suivre le lien.
    onLeave?: (url: string) => void;
};

/**
 * La barre de commandes de l'animateur, masquable pendant la projection. Seul le geste qui a un
 * sens a ce moment de la partie est propose en premier ; le serveur refuse les autres de toute
 * facon. Terminer demande une confirmation : les questions non jouees ne pourront plus l'etre.
 */
export function QuizHostControls({
    phase,
    remaining,
    correctCount,
    processing,
    revealWait,
    winnersUrl,
    gameModeUrl,
    canShowQr,
    onShowQr,
    onGesture,
    onHide,
    onLeave,
}: Props) {
    const { t } = useTranslation();
    const [confirmEnd, setConfirmEnd] = useState(false);
    const canOpen = (phase === 'idle' || phase === 'drawn') && remaining > 0;
    const leave = (url: string) => (event: { preventDefault: () => void }) => {
        if (onLeave) {
            event.preventDefault();
            onLeave(url);
        }
    };

    return (
        <div
            className="flex flex-wrap items-center gap-2 rounded-lg bg-black/60 p-3 text-white backdrop-blur"
            data-test="quiz-host-controls"
        >
            {canOpen ? (
                <Button
                    disabled={processing}
                    onClick={() => onGesture('openNext')}
                    data-test="quiz-open-next"
                >
                    <SkipForward aria-hidden="true" />
                    {phase === 'idle'
                        ? t('quiz.host.start')
                        : t('quiz.host.next')}
                </Button>
            ) : null}
            {phase === 'drawn' && remaining === 0 ? (
                <span className="px-2 text-sm">{t('quiz.host.none_left')}</span>
            ) : null}
            {phase === 'open' ? (
                <Button
                    disabled={processing}
                    onClick={() => onGesture('close')}
                    data-test="quiz-close"
                >
                    <Timer aria-hidden="true" />
                    {t('quiz.host.close_now')}
                </Button>
            ) : null}
            {phase === 'open' || phase === 'closed' ? (
                <Button
                    variant={phase === 'closed' ? 'default' : 'secondary'}
                    disabled={processing || revealWait > 0}
                    onClick={() => onGesture('reveal')}
                    data-test="quiz-reveal"
                >
                    <Eye aria-hidden="true" />
                    {revealWait > 0
                        ? t('quiz.host.reveal_in', { count: revealWait })
                        : t('quiz.host.reveal')}
                </Button>
            ) : null}
            {phase === 'revealed' ? (
                <Button
                    disabled={processing}
                    onClick={() => onGesture('draw')}
                    data-test="quiz-draw"
                >
                    {correctCount === 0 ? (
                        <SkipForward aria-hidden="true" />
                    ) : (
                        <Shuffle aria-hidden="true" />
                    )}
                    {correctCount === 0
                        ? t('quiz.host.continue')
                        : correctCount === 1
                          ? t('quiz.host.designate')
                          : t('quiz.host.draw')}
                </Button>
            ) : null}

            <div className="ml-auto flex flex-wrap gap-2">
                {canShowQr ? (
                    <Button
                        variant="secondary"
                        onClick={onShowQr}
                        data-test="quiz-enlarge-qr"
                    >
                        <QrCode aria-hidden="true" />
                        {t('quiz.host.enlarge_qr')}
                    </Button>
                ) : null}
                {gameModeUrl ? (
                    <Button variant="secondary" asChild>
                        <Link
                            href={gameModeUrl}
                            onClick={leave(gameModeUrl)}
                            data-test="quiz-game-mode-link"
                        >
                            <Gamepad2 aria-hidden="true" />
                            {t('quiz.host.game_mode')}
                        </Link>
                    </Button>
                ) : null}
                {winnersUrl ? (
                    <Button variant="secondary" asChild>
                        <Link
                            href={winnersUrl}
                            onClick={leave(winnersUrl)}
                            data-test="quiz-winners-link"
                        >
                            <Trophy aria-hidden="true" />
                            {t('quiz.editor.winners_link')}
                        </Link>
                    </Button>
                ) : null}
                <Button
                    variant="secondary"
                    onClick={() =>
                        void document.documentElement.requestFullscreen?.()
                    }
                    data-test="quiz-fullscreen"
                >
                    <Maximize aria-hidden="true" />
                    {t('quiz.host.fullscreen')}
                </Button>
                <Button
                    variant="secondary"
                    onClick={onHide}
                    data-test="quiz-hide-controls"
                >
                    <EyeOff aria-hidden="true" />
                    {t('quiz.host.hide_controls')}
                </Button>
                {phase === 'ended' ? null : remaining === 0 ? (
                    <Button
                        size="lg"
                        className="animate-pulse bg-white font-semibold text-black hover:bg-white/90 motion-reduce:animate-none"
                        disabled={processing}
                        onClick={() => setConfirmEnd(true)}
                        data-test="quiz-end"
                    >
                        <Square aria-hidden="true" />
                        {t('quiz.host.end')}
                    </Button>
                ) : (
                    // Tant qu'il reste des questions, terminer ne se fait pas d'un clic egare.
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="secondary" data-test="quiz-more">
                                <MoreHorizontal aria-hidden="true" />
                                {t('quiz.host.more')}
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                variant="destructive"
                                disabled={processing}
                                onSelect={() => setConfirmEnd(true)}
                                data-test="quiz-end"
                            >
                                <Square aria-hidden="true" />
                                {t('quiz.host.end')}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>

            <ConfirmActionDialog
                open={confirmEnd}
                onOpenChange={setConfirmEnd}
                title={t('quiz.host.end_confirm.title')}
                description={
                    remaining === 0
                        ? t('quiz.host.end_confirm.description')
                        : t('quiz.host.end_confirm.description_remaining', {
                              count: remaining,
                          })
                }
                confirmLabel={t('quiz.host.end_confirm.confirm')}
                destructive
                processing={processing}
                testId="quiz-end-confirm"
                onConfirm={() => {
                    setConfirmEnd(false);
                    onGesture('end');
                }}
            />
        </div>
    );
}
