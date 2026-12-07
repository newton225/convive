import { ClipboardPaste } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

type Props = {
    onUseExample: (example: string) => void;
};

const Rules = [
    'round',
    'question',
    'options',
    'true_false',
    'star',
    'types',
    'duration',
    'duplicates',
] as const;

/**
 * Le format du texte a coller, regle par regle, avec un exemple complet qu'on peut inserer tel quel.
 * Les regles sont celles de `QuizTextParser`.
 */
export function QuizTextFormatHelp({ onUseExample }: Props) {
    const { t } = useTranslation();
    const example = t('quiz.import.example_text');

    return (
        <div
            className="bg-muted/50 space-y-3 rounded-lg p-4 text-sm"
            data-test="quiz-import-text-format"
        >
            <p className="font-medium">{t('quiz.import.format_title')}</p>
            <ul className="text-muted-foreground list-disc space-y-1 pl-5">
                {Rules.map((rule) => (
                    <li key={rule}>{t(`quiz.import.text_rules.${rule}`)}</li>
                ))}
            </ul>
            <div className="space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="font-medium">
                        {t('quiz.import.example_title')}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onUseExample(example)}
                        data-test="quiz-import-use-example"
                    >
                        <ClipboardPaste />
                        {t('quiz.import.use_example')}
                    </Button>
                </div>
                <pre className="bg-background overflow-x-auto rounded-md p-3 font-mono text-xs leading-relaxed whitespace-pre">
                    {example}
                </pre>
            </div>
        </div>
    );
}
