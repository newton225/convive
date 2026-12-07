import { Card, CardContent } from '@/components/ui/card';

type Props = {
    text: string;
    help?: string;
    test: string;
};

/**
 * Un etat du jeu sur le telephone de l'invite (attente, reponse enregistree, resultat, fin) : une
 * phrase, et au besoin ce qu'il faut faire ensuite.
 */
export function QuizGuestMessage({ text, help, test }: Props) {
    return (
        <Card data-test={test}>
            <CardContent className="space-y-2 py-8 text-center">
                <p className="text-lg font-semibold">{text}</p>
                {help ? (
                    <p className="text-muted-foreground text-sm">{help}</p>
                ) : null}
            </CardContent>
        </Card>
    );
}
