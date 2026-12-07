import { Form } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState } from 'react';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { formatDateTime } from '@/lib/format-date';
import { copy } from '@/routes/tenants/events/quiz';
import type { QuizCopyTarget } from '@/types';

type Props = {
    tenantSlug: string;
    eventId: number;
    targets: QuizCopyTarget[];
};

/**
 * Copier les manches et les questions de ce jeu dans celui d'un autre evenement (decision du 2026-12-07).
 * Les questions y arrivent a neuf ; ce jeu-ci ne change pas.
 */
export function QuizCopyDialog({ tenantSlug, eventId, targets }: Props) {
    const { t, locale } = useTranslation();
    const [open, setOpen] = useState(false);
    const [target, setTarget] = useState('');

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setTarget('');
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" data-test="quiz-copy-open">
                    <Copy />
                    {t('quiz.copy.open')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('quiz.copy.title')}</DialogTitle>
                    <DialogDescription>
                        {t('quiz.copy.description')}
                    </DialogDescription>
                </DialogHeader>

                {targets.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        {t('quiz.copy.none')}
                    </p>
                ) : (
                    <Form
                        {...copy.form([tenantSlug, eventId])}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOpen(false)}
                        className="space-y-4"
                        data-test="quiz-copy-form"
                    >
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="target_event_id"
                                    value={target}
                                />
                                <div className="grid gap-2">
                                    <Label htmlFor="quiz-copy-target" required>
                                        {t('quiz.copy.target')}
                                    </Label>
                                    <Select
                                        value={target}
                                        onValueChange={setTarget}
                                    >
                                        <SelectTrigger
                                            id="quiz-copy-target"
                                            data-test="quiz-copy-target"
                                        >
                                            <SelectValue
                                                placeholder={t(
                                                    'quiz.copy.placeholder',
                                                )}
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {targets.map((event) => (
                                                <SelectItem
                                                    key={event.id}
                                                    value={String(event.id)}
                                                >
                                                    {event.startsAt
                                                        ? `${event.name} · ${formatDateTime(event.startsAt, locale)}`
                                                        : event.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.target_event_id}
                                    />
                                </div>
                                <DialogFooter>
                                    <SubmitButton
                                        processing={processing}
                                        disabled={target === ''}
                                        data-test="quiz-copy-confirm"
                                    >
                                        {t('quiz.copy.confirm')}
                                    </SubmitButton>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}
