import { FileSpreadsheet, Upload } from 'lucide-react';
import { useState } from 'react';
import type { DragEvent } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    file: File | null;
    onChange: (file: File | null) => void;
};

/**
 * Le fichier Excel ou CSV de l'import : on le glisse dans la zone ou on clique pour le choisir. Le champ de
 * fichier natif reste en dessous, pour le clavier et les lecteurs d'ecran ; un fichier qui n'est ni un
 * .xlsx ni un .csv est refuse ici, le serveur revalide quoi qu'il arrive.
 */
export function QuizFileDropZone({ id, file, onChange }: Props) {
    const { t } = useTranslation();
    const [dragging, setDragging] = useState(false);
    const [refused, setRefused] = useState(false);

    const take = (picked: File | null) => {
        const name = picked?.name.toLowerCase() ?? '';
        const accepted = name.endsWith('.xlsx') || name.endsWith('.csv');
        setRefused(picked !== null && !accepted);
        onChange(accepted ? picked : null);
    };

    const drop = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        setDragging(false);
        take(event.dataTransfer.files[0] ?? null);
    };

    return (
        <div className="grid gap-1">
            <label
                htmlFor={id}
                onDragOver={(event) => {
                    event.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={drop}
                className={cn(
                    'flex min-h-28 cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed p-4 text-center text-sm transition-colors',
                    'focus-within:ring-ring focus-within:ring-2',
                    dragging
                        ? 'border-primary bg-primary/5'
                        : 'border-muted-foreground/30 hover:bg-muted/50',
                )}
                data-test="quiz-import-drop-zone"
            >
                {file ? (
                    <>
                        <FileSpreadsheet
                            className="size-6 text-emerald-600"
                            aria-hidden="true"
                        />
                        <span className="font-medium">{file.name}</span>
                        <span className="text-muted-foreground text-xs">
                            {t('quiz.import.drop.replace')}
                        </span>
                    </>
                ) : (
                    <>
                        <Upload
                            className="text-muted-foreground size-6"
                            aria-hidden="true"
                        />
                        <span className="font-medium">
                            {t('quiz.import.drop.title')}
                        </span>
                        <span className="text-muted-foreground text-xs">
                            {t('quiz.import.drop.hint')}
                        </span>
                    </>
                )}
                <input
                    id={id}
                    type="file"
                    accept=".xlsx,.csv"
                    className="sr-only"
                    onChange={(changed) => {
                        take(changed.target.files?.[0] ?? null);
                        changed.target.value = '';
                    }}
                    data-test="quiz-import-file"
                />
            </label>
            {refused ? (
                <p className="text-destructive text-sm" role="alert">
                    {t('quiz.import.drop.refused')}
                </p>
            ) : null}
        </div>
    );
}
