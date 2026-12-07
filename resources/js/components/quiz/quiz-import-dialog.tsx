import { router, usePage } from '@inertiajs/react';
import { Download, Upload } from 'lucide-react';
import { useState } from 'react';
import { DownloadButton } from '@/components/download-button';
import InputError from '@/components/input-error';
import { SubmitButton } from '@/components/submit-button';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useTranslation } from '@/hooks/use-translation';
import {
    confirm,
    preview,
    template,
} from '@/routes/tenants/events/quiz/import';
import type { QuizImportRow } from '@/types';

type Props = {
    tenantSlug: string;
    eventId: number;
};

type Source = 'text' | 'file';

/**
 * Importer des questions par collage ou par fichier Excel. L'apercu est relu au serveur et
 * n'enregistre rien ; la confirmation renvoie la meme source, relue de nouveau.
 */
export function QuizImportDialog({ tenantSlug, eventId }: Props) {
    const { t } = useTranslation();
    const { flash } = usePage();
    const { errors } = usePage().props;
    const target: [string, number] = [tenantSlug, eventId];
    const [open, setOpen] = useState(false);
    const [source, setSource] = useState<Source>('text');
    const [text, setText] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [rows, setRows] = useState<QuizImportRow[] | null>(null);
    const [processing, setProcessing] = useState(false);

    const payload = () =>
        source === 'text' ? { text } : { file: file ?? undefined };

    const send = (url: string, onSuccess: () => void) =>
        router.post(url, payload(), {
            preserveScroll: true,
            preserveState: true,
            forceFormData: source === 'file',
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess,
        });

    const showPreview = () => send(preview(target).url, () => setRows(null));

    // L'apercu arrive en donnee eclair : on le garde le temps de la fenetre.
    const previewRows = rows ?? flash.quizImportPreview ?? null;
    const invalid = previewRows?.filter((row) => row.errors.length > 0) ?? [];

    const reset = () => {
        setRows([]);
        setText('');
        setFile(null);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    reset();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" data-test="quiz-import-open">
                    <Upload />
                    {t('quiz.editor.import_link')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>{t('quiz.import.title')}</DialogTitle>
                    <DialogDescription>
                        {t('quiz.import.description')}
                    </DialogDescription>
                </DialogHeader>

                {previewRows && previewRows.length > 0 ? (
                    <div className="space-y-4" data-test="quiz-import-preview">
                        <p className="text-sm">
                            {t('quiz.import.summary', {
                                valid: previewRows.length - invalid.length,
                                invalid: invalid.length,
                            })}
                        </p>
                        {invalid.length > 0 ? (
                            <p className="text-destructive text-sm">
                                {t('quiz.import.fix_first')}
                            </p>
                        ) : null}
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('quiz.import.columns.line')}
                                    </TableHead>
                                    <TableHead>
                                        {t('quiz.import.columns.round')}
                                    </TableHead>
                                    <TableHead>
                                        {t('quiz.import.columns.prompt')}
                                    </TableHead>
                                    <TableHead>
                                        {t('quiz.import.columns.type')}
                                    </TableHead>
                                    <TableHead>
                                        {t('quiz.import.columns.answers')}
                                    </TableHead>
                                    <TableHead>
                                        {t('quiz.import.columns.errors')}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {previewRows.map((row) => (
                                    <TableRow
                                        key={`${row.line}-${row.prompt}`}
                                        data-test="quiz-import-row"
                                    >
                                        <TableCell>{row.line}</TableCell>
                                        <TableCell>{row.round}</TableCell>
                                        <TableCell className="max-w-sm whitespace-normal">
                                            {row.prompt}
                                        </TableCell>
                                        <TableCell>
                                            {row.type
                                                ? t(`quiz.types.${row.type}`)
                                                : ''}
                                        </TableCell>
                                        <TableCell>
                                            {row.options
                                                .filter(
                                                    (option) =>
                                                        option.isCorrect,
                                                )
                                                .map((option) => option.label)
                                                .join(', ')}
                                        </TableCell>
                                        <TableCell className="text-destructive max-w-xs whitespace-normal">
                                            {row.errors
                                                .map((error) => t(error))
                                                .join(' ')}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <InputError message={errors.import} />
                        <DialogFooter>
                            <Button
                                variant="outline"
                                onClick={() => setRows([])}
                            >
                                {t('quiz.import.back')}
                            </Button>
                            <SubmitButton
                                type="button"
                                processing={processing}
                                disabled={invalid.length > 0}
                                onClick={() =>
                                    send(confirm(target).url, () => {
                                        setOpen(false);
                                        reset();
                                    })
                                }
                                data-test="quiz-import-confirm"
                            >
                                {t('quiz.import.confirm', {
                                    count: previewRows.length,
                                })}
                            </SubmitButton>
                        </DialogFooter>
                    </div>
                ) : (
                    <div className="space-y-4">
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            value={source}
                            onValueChange={(value) => {
                                if (value === 'text' || value === 'file') {
                                    setSource(value);
                                }
                            }}
                        >
                            <ToggleGroupItem value="text">
                                {t('quiz.import.tab_text')}
                            </ToggleGroupItem>
                            <ToggleGroupItem value="file">
                                {t('quiz.import.tab_file')}
                            </ToggleGroupItem>
                        </ToggleGroup>

                        {source === 'text' ? (
                            <div className="grid gap-2">
                                <Label htmlFor="quiz-import-text" required>
                                    {t('quiz.import.text_label')}
                                </Label>
                                <p className="text-muted-foreground text-sm">
                                    {t('quiz.import.text_help')}
                                </p>
                                <Textarea
                                    id="quiz-import-text"
                                    rows={14}
                                    value={text}
                                    onChange={(changed) =>
                                        setText(changed.target.value)
                                    }
                                    className="font-mono text-sm"
                                    data-test="quiz-import-text"
                                />
                                <InputError message={errors.text} />
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="quiz-import-file" required>
                                    {t('quiz.import.file_label')}
                                </Label>
                                <p className="text-muted-foreground text-sm">
                                    {t('quiz.import.file_help')}
                                </p>
                                <Input
                                    id="quiz-import-file"
                                    type="file"
                                    accept=".xlsx"
                                    onChange={(changed) =>
                                        setFile(
                                            changed.target.files?.[0] ?? null,
                                        )
                                    }
                                    data-test="quiz-import-file"
                                />
                                <InputError message={errors.file} />
                                <DownloadButton
                                    variant="link"
                                    className="justify-start px-0"
                                    href={template(target).url}
                                >
                                    <Download />
                                    {t('quiz.import.template')}
                                </DownloadButton>
                            </div>
                        )}

                        {previewRows &&
                        previewRows.length === 0 &&
                        rows === null ? (
                            <p className="text-muted-foreground text-sm">
                                {t('quiz.import.empty')}
                            </p>
                        ) : null}

                        <DialogFooter>
                            <SubmitButton
                                type="button"
                                processing={processing}
                                disabled={
                                    source === 'text'
                                        ? text.trim() === ''
                                        : !file
                                }
                                onClick={showPreview}
                                data-test="quiz-import-preview-submit"
                            >
                                {t('quiz.import.preview')}
                            </SubmitButton>
                        </DialogFooter>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
