import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    qr: string;
    url: string | null;
};

/**
 * Le QR code du jeu en grand sur l'ecran projete, pour les retardataires et le fond de la salle
 * (decision du 2026-12-08). L'image est vectorielle, nette a toute taille ; elle prend la hauteur de
 * l'ecran moins le titre et l'adresse.
 */
export function QuizQrDialog({ open, onOpenChange, qr, url }: Props) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className="flex w-auto max-w-[95vw] flex-col items-center sm:max-w-[95vw]"
                data-test="quiz-qr-dialog"
            >
                <DialogHeader className="items-center">
                    <DialogTitle className="text-3xl">
                        {t('quiz.host.scan_to_play')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('quiz.host.enlarge_qr_help')}
                    </DialogDescription>
                </DialogHeader>
                <img
                    src={qr}
                    alt={t('quiz.host.scan_to_play')}
                    className="size-[min(70vh,85vw)] rounded-lg bg-white p-2"
                />
                {url ? (
                    <p className="text-muted-foreground max-w-[70vh] text-center text-sm break-all">
                        {url}
                    </p>
                ) : null}
            </DialogContent>
        </Dialog>
    );
}
