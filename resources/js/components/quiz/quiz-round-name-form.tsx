import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { SubmitButton } from '@/components/submit-button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { store, update } from '@/routes/tenants/events/quiz/rounds';

type Props = {
    tenantSlug: string;
    eventId: number;
    // Absent : ajoute une manche. Present : renomme celle-ci.
    round?: { id: number; name: string };
    onDone?: () => void;
};

/**
 * Le nom d'une manche, pour l'ajouter ou la renommer.
 */
export function QuizRoundNameForm({
    tenantSlug,
    eventId,
    round,
    onDone,
}: Props) {
    const { t } = useTranslation();
    const action = round
        ? update.form([tenantSlug, eventId, round.id])
        : store.form([tenantSlug, eventId]);
    const inputId = round ? `quiz-round-${round.id}` : 'quiz-round-new';

    return (
        <Form
            {...action}
            resetOnSuccess
            onSuccess={() => onDone?.()}
            options={{ preserveScroll: true }}
            className="flex flex-wrap items-end gap-3"
            data-test={round ? 'quiz-round-rename-form' : 'quiz-round-add-form'}
        >
            {({ errors, processing }) => (
                <>
                    <div className="grid min-w-56 flex-1 gap-2">
                        <Label htmlFor={inputId} required>
                            {t('quiz.editor.round_name')}
                        </Label>
                        <Input
                            id={inputId}
                            name="name"
                            required
                            maxLength={120}
                            defaultValue={round?.name ?? ''}
                            data-test="quiz-round-name"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <SubmitButton processing={processing}>
                        {round
                            ? t('quiz.editor.rename')
                            : t('quiz.editor.add_round')}
                    </SubmitButton>
                </>
            )}
        </Form>
    );
}
