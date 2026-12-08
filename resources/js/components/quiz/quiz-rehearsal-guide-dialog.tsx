import { CircleHelp } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';

const Sections = [
    { key: 'prepare', steps: 4 },
    { key: 'play', steps: 5 },
    { key: 'after', steps: 3 },
] as const;

/**
 * Comment se deroule la partie d'essai, pas a pas (demande du 2026-12-08). Les libelles cites sont
 * ceux des boutons de l'interface.
 */
export function QuizRehearsalGuideDialog() {
    const { t } = useTranslation();

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    data-test="quiz-rehearsal-guide"
                >
                    <CircleHelp />
                    {t('quiz.rehearsal.guide.open')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto text-sm sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('quiz.rehearsal.guide.title')}</DialogTitle>
                    <DialogDescription>
                        {t('quiz.rehearsal.guide.description')}
                    </DialogDescription>
                </DialogHeader>

                {Sections.map((section) => (
                    <section key={section.key} className="space-y-2">
                        <h3 className="font-semibold">
                            {t(`quiz.rehearsal.guide.${section.key}.title`)}
                        </h3>
                        <ol className="list-decimal space-y-1.5 pl-5">
                            {Array.from(
                                { length: section.steps },
                                (_, index) => (
                                    <li key={index}>
                                        {t(
                                            `quiz.rehearsal.guide.${section.key}.step_${index + 1}`,
                                        )}
                                    </li>
                                ),
                            )}
                        </ol>
                    </section>
                ))}
            </DialogContent>
        </Dialog>
    );
}
