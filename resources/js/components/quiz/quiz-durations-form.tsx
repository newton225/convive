import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { SubmitButton } from '@/components/submit-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { durations } from '@/routes/tenants/events/quiz';

type Props = {
    tenantSlug: string;
    eventId: number;
    // Les questions cochees dans les manches ; aucune : toutes les questions du jeu.
    selectedIds: number[];
    onClear: () => void;
};

/**
 * La meme duree pour les questions cochees, d'une ou plusieurs manches, ou pour toutes (decision du
 * 2026-12-07). Les questions deja jouees gardent la leur ; le serveur le garantit.
 */
export function QuizDurationsForm({
    tenantSlug,
    eventId,
    selectedIds,
    onClear,
}: Props) {
    const { t } = useTranslation();
    const count = selectedIds.length;

    return (
        <section
            className="sticky top-2 z-10 space-y-3 rounded-xl bg-white p-5 dark:bg-neutral-900"
            data-test="quiz-durations"
        >
            <div className="space-y-1">
                <h2 className="font-semibold">
                    {t('quiz.editor.durations.title')}
                </h2>
                <p className="text-muted-foreground text-sm">
                    {t('quiz.editor.durations.help')}
                </p>
            </div>
            <Form
                {...durations.form([tenantSlug, eventId])}
                options={{ preserveScroll: true }}
                onSuccess={onClear}
                className="flex flex-wrap items-end gap-3"
                data-test="quiz-durations-form"
            >
                {({ errors, processing }) => (
                    <>
                        {selectedIds.map((id) => (
                            <input
                                key={id}
                                type="hidden"
                                name="question_ids[]"
                                value={id}
                            />
                        ))}
                        <div className="flex min-w-56 flex-1 flex-wrap items-center gap-3 text-sm">
                            <span data-test="quiz-durations-selected">
                                {count === 0
                                    ? t('quiz.editor.durations.none_selected')
                                    : t('quiz.editor.durations.selected', {
                                          count,
                                      })}
                            </span>
                            {count > 0 ? (
                                <Button
                                    type="button"
                                    variant="link"
                                    size="sm"
                                    className="px-0"
                                    onClick={onClear}
                                    data-test="quiz-durations-clear"
                                >
                                    {t('quiz.editor.durations.clear')}
                                </Button>
                            ) : null}
                            <InputError message={errors.question_ids} />
                        </div>
                        <div className="grid w-48 gap-2">
                            <Label htmlFor="quiz-durations-seconds" required>
                                {t('quiz.editor.durations.seconds')}
                            </Label>
                            <Input
                                id="quiz-durations-seconds"
                                name="duration_seconds"
                                type="number"
                                min={5}
                                max={120}
                                defaultValue={20}
                                required
                                data-test="quiz-durations-seconds"
                            />
                            <InputError message={errors.duration_seconds} />
                        </div>
                        <SubmitButton processing={processing}>
                            {count === 0
                                ? t('quiz.editor.durations.apply_all')
                                : t('quiz.editor.durations.apply_selected', {
                                      count,
                                  })}
                        </SubmitButton>
                    </>
                )}
            </Form>
        </section>
    );
}
