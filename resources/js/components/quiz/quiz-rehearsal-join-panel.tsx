import { Form } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import InputError from '@/components/input-error';
import { SubmitButton } from '@/components/submit-button';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { join } from '@/routes/public/quiz/trial';
import type { QuizRefusalReason } from '@/types';

type Props = {
    token: string;
    code: string;
    refusal: QuizRefusalReason | null;
};

/**
 * Rejoindre la partie d'essai (decision du 2026-12-07) : un prenom, ni billet ni QR de billet.
 */
export function QuizRehearsalJoinPanel({ token, code, refusal }: Props) {
    const { t } = useTranslation();

    return (
        <Card data-test="quiz-join">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <FlaskConical className="size-5" aria-hidden="true" />
                    {t('quiz.rehearsal.guest.join_title')}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <Form
                    {...join.form([token, code])}
                    className="space-y-4"
                    data-test="quiz-rehearsal-join"
                >
                    {({ errors, processing }) => (
                        <>
                            {refusal ? (
                                <Alert
                                    variant="destructive"
                                    data-test="quiz-refusal"
                                >
                                    <AlertDescription>
                                        {t(`quiz.guest.refused.${refusal}`)}
                                    </AlertDescription>
                                </Alert>
                            ) : null}
                            <p className="text-muted-foreground text-sm">
                                {t('quiz.rehearsal.guest.join_help')}
                            </p>
                            <div className="grid gap-2">
                                <Label htmlFor="quiz-rehearsal-name" required>
                                    {t('quiz.rehearsal.guest.name')}
                                </Label>
                                <Input
                                    id="quiz-rehearsal-name"
                                    name="name"
                                    required
                                    maxLength={40}
                                    autoComplete="given-name"
                                    className="h-12"
                                    data-test="quiz-rehearsal-name"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <SubmitButton
                                size="lg"
                                className="h-12 w-full"
                                processing={processing}
                                data-test="quiz-rehearsal-submit"
                            >
                                {t('quiz.rehearsal.guest.submit')}
                            </SubmitButton>
                        </>
                    )}
                </Form>
            </CardContent>
        </Card>
    );
}
