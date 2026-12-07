import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { SubmitButton } from '@/components/submit-button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { durations } from '@/routes/tenants/events/quiz';

type Props = {
    tenantSlug: string;
    eventId: number;
    rounds: { id: number; name: string }[];
};

const AllRounds = 'all';

/**
 * La meme duree pour toutes les questions du jeu, ou pour celles d'une manche (decision du 2026-12-07).
 * Les questions deja jouees gardent la leur ; une question seule se regle dans son formulaire.
 */
export function QuizDurationsForm({ tenantSlug, eventId, rounds }: Props) {
    const { t } = useTranslation();
    const [scope, setScope] = useState<string>(AllRounds);

    return (
        <section className="space-y-3 rounded-xl bg-white p-5 dark:bg-neutral-900">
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
                className="flex flex-wrap items-end gap-3"
                data-test="quiz-durations-form"
            >
                {({ errors, processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="quiz_round_id"
                            value={scope === AllRounds ? '' : scope}
                        />
                        <div className="grid min-w-56 flex-1 gap-2">
                            <Label htmlFor="quiz-durations-scope">
                                {t('quiz.editor.durations.scope')}
                            </Label>
                            <Select value={scope} onValueChange={setScope}>
                                <SelectTrigger
                                    id="quiz-durations-scope"
                                    data-test="quiz-durations-scope"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={AllRounds}>
                                        {t('quiz.editor.durations.all')}
                                    </SelectItem>
                                    {rounds.map((round) => (
                                        <SelectItem
                                            key={round.id}
                                            value={String(round.id)}
                                        >
                                            {round.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.quiz_round_id} />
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
                            {t('quiz.editor.durations.apply')}
                        </SubmitButton>
                    </>
                )}
            </Form>
        </section>
    );
}
