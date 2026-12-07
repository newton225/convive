import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';

const Columns = [
    'round',
    'question',
    'type',
    'options',
    'answers',
    'duration',
] as const;

/**
 * Les colonnes du modele Excel, ce que chacune attend et un exemple. Les noms sont ceux de la premiere
 * ligne du modele (`QuizTemplateExport::Headings`), a ne pas changer.
 */
export function QuizFileFormatHelp() {
    const { t } = useTranslation();

    return (
        <div
            className="bg-muted/50 space-y-3 rounded-lg p-4 text-sm"
            data-test="quiz-import-file-format"
        >
            <p className="font-medium">{t('quiz.import.format_title')}</p>
            <p className="text-muted-foreground">
                {t('quiz.import.file_intro')}
            </p>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>
                            {t('quiz.import.file_columns.column')}
                        </TableHead>
                        <TableHead>
                            {t('quiz.import.file_columns.content')}
                        </TableHead>
                        <TableHead>
                            {t('quiz.import.file_columns.example')}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {Columns.map((column) => (
                        <TableRow key={column}>
                            <TableCell className="font-mono text-xs font-medium whitespace-nowrap">
                                {t(`quiz.import.file_rows.${column}.name`)}
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                {t(`quiz.import.file_rows.${column}.content`)}
                            </TableCell>
                            <TableCell className="text-muted-foreground whitespace-normal">
                                {t(`quiz.import.file_rows.${column}.example`)}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
