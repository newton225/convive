import { router } from '@inertiajs/react';
import { BrowserQRCodeReader, type IScannerControls } from '@zxing/browser';
import { Gamepad2, ScanLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import type { QuizLinkedTicket, QuizRefusalReason } from '@/types';

type Props = {
    // L'adresse qui rejoint : celle du jeu, ou celle de la partie d'essai a cartes.
    joinUrl: string;
    linkedTicket: QuizLinkedTicket | null;
    refusal: QuizRefusalReason | null;
    // La carte d'essai venue de son billet en ligne.
    linkedCard?: { code: string; name: string } | null;
};

/**
 * Rejoindre le jeu (spec, « S'identifier ») : en un toucher quand l'invite arrive du bouton
 * « Jouer » de son billet, ou en scannant le QR d'un billet imprime avec l'appareil photo.
 */
export function QuizJoinPanel({
    joinUrl,
    linkedTicket,
    linkedCard,
    refusal,
}: Props) {
    const { t } = useTranslation();
    const [scanning, setScanning] = useState(false);
    const [cameraError, setCameraError] = useState(false);
    const [processing, setProcessing] = useState(false);
    const videoRef = useRef<HTMLVideoElement>(null);
    const cardRef = useRef<HTMLDivElement>(null);

    const submit = (data: Record<string, string | number>) =>
        router.post(joinUrl, data, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });

    // Meme garde-fous que l'ecran de scan : une camera qui repond apres le depart est coupee, et
    // toutes les pistes s'arretent au nettoyage.
    useEffect(() => {
        if (!scanning) {
            return;
        }

        let cancelled = false;
        let controls: IScannerControls | null = null;
        const video = videoRef.current;

        // La camera en haut de l'ecran : le billet se vise sans faire defiler.
        cardRef.current?.scrollIntoView?.({ block: 'start' });

        new BrowserQRCodeReader()
            .decodeFromVideoDevice(undefined, video ?? undefined, (decoded) => {
                if (cancelled || !decoded) {
                    return;
                }

                cancelled = true;
                setScanning(false);
                submit({ qr: decoded.getText() });
            })
            .then((started) => {
                controls = started;

                if (cancelled) {
                    started.stop();
                }
            })
            .catch(() => {
                if (!cancelled) {
                    setCameraError(true);
                    setScanning(false);
                }
            });

        return () => {
            cancelled = true;
            controls?.stop();

            if (video?.srcObject instanceof MediaStream) {
                video.srcObject.getTracks().forEach((track) => track.stop());
                video.srcObject = null;
            }
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [scanning]);

    return (
        <Card ref={cardRef} data-test="quiz-join">
            <CardHeader>
                <CardTitle>{t('quiz.guest.join_title')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
                {/* Pendant le scan, l'image passe tout en haut et les explications s'effacent. */}
                {scanning ? (
                    <div className="bg-muted mx-auto aspect-square max-h-[55vh] w-full overflow-hidden rounded-lg">
                        <video
                            ref={videoRef}
                            className="h-full w-full object-cover"
                            data-test="quiz-scan-video"
                            muted
                            playsInline
                        />
                    </div>
                ) : (
                    <>
                        {refusal ? (
                            <Alert
                                variant="destructive"
                                data-test="quiz-refusal"
                            >
                                <AlertDescription>
                                    {t(`quiz.guest.refused.${refusal}`)}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        {linkedCard ? (
                            <Button
                                type="button"
                                size="lg"
                                className="h-12 w-full"
                                disabled={processing}
                                onClick={() => submit({ qr: linkedCard.code })}
                                data-test="quiz-join-linked"
                            >
                                <Gamepad2 aria-hidden="true" />
                                {t('quiz.guest.join_as', {
                                    name: linkedCard.name,
                                })}
                            </Button>
                        ) : linkedTicket ? (
                            <Button
                                type="button"
                                size="lg"
                                className="h-12 w-full"
                                disabled={processing}
                                onClick={() =>
                                    submit({
                                        ticket: linkedTicket.id,
                                        signature: linkedTicket.signature,
                                    })
                                }
                                data-test="quiz-join-linked"
                            >
                                <Gamepad2 aria-hidden="true" />
                                {t('quiz.guest.join_as', {
                                    name: linkedTicket.name,
                                })}
                            </Button>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                {t('quiz.guest.join_help')}
                            </p>
                        )}
                    </>
                )}

                <div className="space-y-3">
                    {scanning ? null : (
                        <p className="text-muted-foreground text-sm">
                            {t('quiz.guest.printed_help')}
                        </p>
                    )}

                    {cameraError ? (
                        <p
                            className="text-destructive text-sm"
                            data-test="quiz-camera-error"
                        >
                            {t('quiz.guest.camera_denied')}
                        </p>
                    ) : null}

                    <Button
                        type="button"
                        variant="secondary"
                        size="lg"
                        className="h-12 w-full"
                        disabled={processing}
                        onClick={() => {
                            setCameraError(false);
                            setScanning((current) => !current);
                        }}
                        data-test="quiz-scan-toggle"
                    >
                        <ScanLine aria-hidden="true" />
                        {scanning
                            ? t('quiz.guest.scan_stop')
                            : t('quiz.guest.scan_start')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
