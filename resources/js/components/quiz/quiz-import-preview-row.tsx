import { Check } from 'lucide-react';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { QuizImportRow } from '@/types';

type Props = {
    row: QuizImportRow;
    // La colonne des problemes n'apparait que si au moins une ligne en a un.
    showProblems: boolean;
};

/**
 * Une ligne de l'apercu d'import : l'enonce, ses propositions avec la bonne reponse en gras, et ce qui
 * empeche l'import s'il y a lieu. Le but est de verifier les reponses sans retourner au fichier.
 */
export function QuizImportPreviewRow({ row, showProblems }: Props) {
    const { t } = useTranslation();
    const isTrueFalse = row.type === 'true_false';

    return (
        <TableRow data-test="quiz-import-row">
            <TableCell className="align-top">{row.line}</TableCell>
            <TableCell className="max-w-40 align-top whitespace-normal">
                {row.round}
            </TableCell>
            <TableCell className="max-w-sm align-top whitespace-normal">
                <p>{row.prompt}</p>
                <p className="text-muted-foreground mt-1 text-xs">
                    {[
                        row.type ? t(`quiz.types.${row.type}`) : null,
                        t('quiz.import.seconds', {
                            seconds: row.durationSeconds,
                        }),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            </TableCell>
            <TableCell className="align-top whitespace-normal">
                <ul className="space-y-0.5" data-test="quiz-import-options">
                    {row.options.map((option) => (
                        <li
                            key={option.label}
                            className={cn(
                                'flex items-start gap-1',
                                option.isCorrect
                                    ? 'font-semibold'
                                    : 'text-muted-foreground',
                            )}
                        >
                            <span>
                                {isTrueFalse
                                    ? option.text
                                    : `${option.label}. ${option.text}`}
                            </span>
                            {option.isCorrect ? (
                                <Check
                                    className="mt-0.5 size-4 shrink-0 text-emerald-600"
                                    aria-label={t('quiz.import.correct')}
                                />
                            ) : null}
                        </li>
                    ))}
                </ul>
            </TableCell>
            {showProblems ? (
                <TableCell className="max-w-xs align-top whitespace-normal">
                    {row.errors.length > 0 ? (
                        <span className="text-destructive">
                            {row.errors.map((error) => t(error)).join(' ')}
                        </span>
                    ) : (
                        <span className="text-emerald-600">
                            {t('quiz.import.row_ok')}
                        </span>
                    )}
                </TableCell>
            ) : null}
        </TableRow>
    );
}
