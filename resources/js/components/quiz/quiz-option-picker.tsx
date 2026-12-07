import { Check } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { QuizLiveQuestion } from '@/types';

type Props = {
    question: QuizLiveQuestion;
    disabled?: boolean;
    processing?: boolean;
    onSubmit: (optionIds: number[]) => void;
};

/**
 * Les propositions d'une question sur le telephone. Choix unique et vrai ou faux : toucher une
 * proposition remplace la precedente. Choix multiple : les touchers se cumulent. La reponse part
 * au bouton « Valider », jamais au premier toucher, pour laisser corriger un doigt qui glisse.
 */
export function QuizOptionPicker({
    question,
    disabled = false,
    processing = false,
    onSubmit,
}: Props) {
    const { t } = useTranslation();
    const [selected, setSelected] = useState<number[]>([]);
    const multiple = question.type === 'multiple';

    const toggle = (id: number) => {
        if (!multiple) {
            setSelected([id]);

            return;
        }

        setSelected((current) =>
            current.includes(id)
                ? current.filter((value) => value !== id)
                : [...current, id],
        );
    };

    return (
        <div className="space-y-4">
            {multiple ? (
                <p
                    className="text-muted-foreground text-sm"
                    data-test="quiz-multiple-hint"
                >
                    {t('quiz.guest.multiple_hint')}
                </p>
            ) : null}

            <div
                role={multiple ? 'group' : 'radiogroup'}
                aria-label={question.prompt}
                className="grid gap-3"
            >
                {question.options.map((option) => {
                    const isSelected = selected.includes(option.id);

                    return (
                        <button
                            key={option.id}
                            type="button"
                            role={multiple ? 'checkbox' : 'radio'}
                            aria-checked={isSelected}
                            disabled={disabled}
                            onClick={() => toggle(option.id)}
                            data-test={`quiz-option-${option.label}`}
                            className={cn(
                                'flex min-h-14 w-full items-center gap-3 rounded-lg border-2 px-4 py-3 text-left transition-colors duration-150',
                                'focus-visible:ring-ring focus-visible:ring-2 focus-visible:outline-none disabled:opacity-60',
                                isSelected
                                    ? 'border-[var(--brand-primary)] bg-[var(--brand-primary)]/10'
                                    : 'border-border bg-card',
                            )}
                        >
                            <span className="bg-muted flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold">
                                {isSelected ? (
                                    <Check
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    option.label.slice(0, 1)
                                )}
                            </span>
                            <span className="text-base">{option.text}</span>
                        </button>
                    );
                })}
            </div>

            <Button
                type="button"
                size="lg"
                className="h-12 w-full"
                disabled={disabled || processing || selected.length === 0}
                onClick={() => onSubmit(selected)}
                data-test="quiz-submit"
            >
                {t('quiz.guest.submit')}
            </Button>
        </div>
    );
}
