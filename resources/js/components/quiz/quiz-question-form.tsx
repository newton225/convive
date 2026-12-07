import { Form } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentRef } from 'react';
import InputError from '@/components/input-error';
import { RequiredFieldsNote } from '@/components/required-fields-note';
import { SubmitButton } from '@/components/submit-button';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { validatedFieldName } from '@/lib/validated-field';
import { store, update } from '@/routes/tenants/events/quiz/questions';
import type { QuizEditorQuestion, QuizQuestionTypeValue } from '@/types';

type DraftOption = { text: string; isCorrect: boolean };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    tenantSlug: string;
    eventId: number;
    roundId: number;
    question: QuizEditorQuestion | null;
};

const Types: QuizQuestionTypeValue[] = ['single', 'multiple', 'true_false'];
const Letters = ['A', 'B', 'C', 'D'];
const DefaultDuration = 20;

const blankOptions = (type: QuizQuestionTypeValue): DraftOption[] =>
    type === 'true_false'
        ? [
              { text: '', isCorrect: true },
              { text: '', isCorrect: false },
          ]
        : Letters.map(() => ({ text: '', isCorrect: false }));

/**
 * Creer ou modifier une question : type, enonce, duree et propositions. Les regles (une seule bonne
 * reponse pour un choix unique, au moins une pour un choix multiple) sont celles de la Form Request,
 * rejouees au serveur a la sortie de chaque champ.
 */
export function QuizQuestionForm({
    open,
    onOpenChange,
    tenantSlug,
    eventId,
    roundId,
    question,
}: Props) {
    const { t } = useTranslation();
    const formRef =
        useRef<ComponentRef<typeof Form<Record<string, string>>>>(null);
    const [type, setType] = useState<QuizQuestionTypeValue>(
        question?.type ?? 'single',
    );
    const [options, setOptions] = useState<DraftOption[]>(
        question
            ? question.options.map((option) => ({
                  text: option.text,
                  isCorrect: option.isCorrect,
              }))
            : blankOptions('single'),
    );

    const action = question
        ? update.form([tenantSlug, eventId, question.id])
        : store.form([tenantSlug, eventId, roundId]);

    const changeType = (next: QuizQuestionTypeValue) => {
        setType(next);

        if (next === 'true_false' || type === 'true_false') {
            setOptions(blankOptions(next));
        } else if (next === 'single') {
            // Passer a un choix unique ne garde que la premiere bonne reponse cochee.
            const first = options.findIndex((option) => option.isCorrect);
            setOptions(
                options.map((option, index) => ({
                    ...option,
                    isCorrect: index === first,
                })),
            );
        }
    };

    const toggleCorrect = (index: number, checked: boolean) => {
        setOptions(
            options.map((option, position) => {
                if (position === index) {
                    return { ...option, isCorrect: checked };
                }

                return type === 'multiple' || !checked
                    ? option
                    : { ...option, isCorrect: false };
            }),
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {question
                            ? t('quiz.editor.edit_question')
                            : t('quiz.editor.new_question')}
                    </DialogTitle>
                    <DialogDescription>
                        {type === 'multiple'
                            ? t('quiz.editor.fields.correct_help_multiple')
                            : t('quiz.editor.fields.correct_help_single')}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    ref={formRef}
                    {...action}
                    validationTimeout={400}
                    onBlur={(left) => {
                        const field = validatedFieldName(left.target);

                        if (field !== null) {
                            formRef.current?.validate(field);
                        }
                    }}
                    onSuccess={() => onOpenChange(false)}
                    options={{ preserveScroll: true }}
                    className="space-y-5"
                    data-test="quiz-question-form"
                >
                    {({ errors, processing }) => (
                        <>
                            <RequiredFieldsNote />
                            <InputError message={errors.question} />

                            <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
                                <div className="grid gap-2">
                                    <Label htmlFor="quiz-type" required>
                                        {t('quiz.editor.fields.type')}
                                    </Label>
                                    <Select
                                        name="type"
                                        value={type}
                                        onValueChange={(value) =>
                                            changeType(
                                                value as QuizQuestionTypeValue,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id="quiz-type"
                                            data-test="quiz-question-type"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Types.map((value) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {t(`quiz.types.${value}`)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.type} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="quiz-duration" required>
                                        {t('quiz.editor.fields.duration')}
                                    </Label>
                                    <Input
                                        id="quiz-duration"
                                        name="duration_seconds"
                                        type="number"
                                        min={5}
                                        max={120}
                                        required
                                        defaultValue={
                                            question?.durationSeconds ??
                                            DefaultDuration
                                        }
                                        data-test="quiz-question-duration"
                                    />
                                    <InputError
                                        message={errors.duration_seconds}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="quiz-prompt" required>
                                    {t('quiz.editor.fields.prompt')}
                                </Label>
                                <Textarea
                                    id="quiz-prompt"
                                    name="prompt"
                                    required
                                    maxLength={1000}
                                    rows={3}
                                    defaultValue={question?.prompt ?? ''}
                                    data-test="quiz-question-prompt"
                                />
                                <InputError message={errors.prompt} />
                            </div>

                            <fieldset className="space-y-3">
                                <legend className="text-sm font-medium">
                                    {t('quiz.editor.fields.options')}
                                </legend>
                                {options.map((option, index) => {
                                    const label =
                                        type === 'true_false'
                                            ? t(
                                                  index === 0
                                                      ? 'quiz.true'
                                                      : 'quiz.false',
                                              )
                                            : Letters[index];

                                    return (
                                        <div
                                            key={`${type}-${index}`}
                                            className="flex items-center gap-3"
                                            data-test="quiz-option-row"
                                        >
                                            <input
                                                type="hidden"
                                                name={`options[${index}][is_correct]`}
                                                value={
                                                    option.isCorrect ? '1' : '0'
                                                }
                                            />
                                            <Checkbox
                                                checked={option.isCorrect}
                                                onCheckedChange={(checked) =>
                                                    toggleCorrect(
                                                        index,
                                                        checked === true,
                                                    )
                                                }
                                                aria-label={`${t('quiz.editor.fields.correct')} ${label}`}
                                                data-test="quiz-option-correct"
                                            />
                                            {type === 'true_false' ? (
                                                <span className="font-medium">
                                                    {label}
                                                </span>
                                            ) : (
                                                <>
                                                    <span className="w-5 font-mono text-sm">
                                                        {label}
                                                    </span>
                                                    <Input
                                                        name={`options[${index}][text]`}
                                                        value={option.text}
                                                        required
                                                        maxLength={500}
                                                        aria-label={t(
                                                            'quiz.editor.fields.option',
                                                            { label },
                                                        )}
                                                        onChange={(changed) =>
                                                            setOptions(
                                                                options.map(
                                                                    (
                                                                        current,
                                                                        position,
                                                                    ) =>
                                                                        position ===
                                                                        index
                                                                            ? {
                                                                                  ...current,
                                                                                  text: changed
                                                                                      .target
                                                                                      .value,
                                                                              }
                                                                            : current,
                                                                ),
                                                            )
                                                        }
                                                        data-test="quiz-option-text"
                                                    />
                                                    {options.length > 2 ? (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={t(
                                                                'quiz.editor.fields.remove_option',
                                                            )}
                                                            onClick={() =>
                                                                setOptions(
                                                                    options.filter(
                                                                        (
                                                                            _,
                                                                            position,
                                                                        ) =>
                                                                            position !==
                                                                            index,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            <X />
                                                        </Button>
                                                    ) : null}
                                                </>
                                            )}
                                        </div>
                                    );
                                })}
                                {type !== 'true_false' &&
                                options.length < Letters.length ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            setOptions([
                                                ...options,
                                                { text: '', isCorrect: false },
                                            ])
                                        }
                                    >
                                        <Plus />
                                        {t('quiz.editor.fields.add_option')}
                                    </Button>
                                ) : null}
                                <InputError message={errors.options} />
                            </fieldset>

                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('common.actions.cancel')}
                                    </Button>
                                </DialogClose>
                                <SubmitButton
                                    processing={processing}
                                    data-test="quiz-question-submit"
                                >
                                    {t('common.actions.save')}
                                </SubmitButton>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
