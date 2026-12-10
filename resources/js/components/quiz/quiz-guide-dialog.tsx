import { BookOpen } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';

type Props = {
    // L'ecran projete est sur fond de couleur : le bouton s'y fond moins en variante secondaire.
    variant?: 'outline' | 'secondary';
};

const Sections = [
    { key: 'prepare', steps: 4 },
    { key: 'day', steps: 5 },
    { key: 'rules', steps: 6 },
] as const;

const Commands = [
    { key: 'open', shortcut: null },
    { key: 'close', shortcut: null },
    { key: 'reveal', shortcut: 'R' },
    { key: 'podium', shortcut: 'P' },
    { key: 'qr', shortcut: 'Q' },
    { key: 'hide', shortcut: 'H' },
] as const;

/**
 * Le mode d'emploi du jeu, consultable a tout moment : preparer, animer, regles appliquees par le
 * serveur, commandes et touches de l'animateur, remise des lots, fin du jeu. Les libelles cites sont ceux des boutons de l'interface.
 */
export function QuizGuideDialog({ variant = 'outline' }: Props) {
    const { t } = useTranslation();

    const steps = (section: string, count: number) => (
        <ol className="list-decimal space-y-1.5 pl-5">
            {Array.from({ length: count }, (_, index) => (
                <li key={index}>
                    {t(`quiz.guide.${section}.step_${index + 1}`)}
                </li>
            ))}
        </ol>
    );

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant={variant} data-test="quiz-guide-open">
                    <BookOpen />
                    {t('quiz.guide.open')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto text-sm sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{t('quiz.guide.title')}</DialogTitle>
                    <DialogDescription>
                        {t('quiz.guide.description')}
                    </DialogDescription>
                </DialogHeader>

                {Sections.map((section) => (
                    <section key={section.key} className="space-y-2">
                        <h3 className="font-semibold">
                            {t(`quiz.guide.${section.key}.title`)}
                        </h3>
                        {steps(section.key, section.steps)}
                    </section>
                ))}

                <section className="space-y-2">
                    <h3 className="font-semibold">
                        {t('quiz.guide.commands.title')}
                    </h3>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>
                                    {t('quiz.guide.commands.action')}
                                </TableHead>
                                <TableHead>
                                    {t('quiz.guide.commands.button')}
                                </TableHead>
                                <TableHead>
                                    {t('quiz.guide.commands.key')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {Commands.map((command) => (
                                <TableRow key={command.key}>
                                    <TableCell className="whitespace-normal">
                                        {t(
                                            `quiz.guide.commands.${command.key}`,
                                        )}
                                    </TableCell>
                                    <TableCell className="font-medium whitespace-normal">
                                        {t(
                                            `quiz.guide.commands.${command.key}_button`,
                                        )}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        <kbd className="bg-muted rounded border px-1.5 py-0.5 font-mono text-xs">
                                            {command.shortcut === null
                                                ? t('quiz.guide.commands.space')
                                                : command.key === 'hide' ||
                                                    command.key === 'qr'
                                                  ? command.shortcut
                                                  : t(
                                                        'quiz.guide.commands.space_or',
                                                        {
                                                            key: command.shortcut,
                                                        },
                                                    )}
                                        </kbd>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="text-muted-foreground">
                        {t('quiz.guide.commands.note')}
                    </p>
                </section>

                <section className="space-y-2">
                    <h3 className="font-semibold">
                        {t('quiz.guide.prizes.title')}
                    </h3>
                    {steps('prizes', 3)}
                </section>

                <section className="space-y-2">
                    <h3 className="font-semibold">
                        {t('quiz.guide.end.title')}
                    </h3>
                    {steps('end', 4)}
                </section>
            </DialogContent>
        </Dialog>
    );
}
