import { useEffect, useRef, useState } from 'react';
import { echo } from '@/lib/echo';
import type { QuizState } from '@/types';

type Handlers = {
    // Nouvel etat public de la partie (question lancee, close, reponse, tirage, fin).
    onState: (state: QuizState) => void;
    // Nombre de reponses a la question ouverte, regroupe au plus une fois par seconde.
    onAnswers?: (questionId: number, count: number) => void;
    // Nombre de telephones qui jouent, a chaque arrivee ou liberation.
    onPlayers?: (count: number) => void;
    // A chaque (re)connexion : relire l'etat au serveur, un evenement a pu etre manque.
    onConnected?: () => void;
};

/**
 * Suit le canal public du jeu sur Reverb (`quiz.{organisation}.{jeu}`). La page relit l'etat au
 * serveur a chaque reconnexion (spec, « Reprise ») : le canal ne rejoue pas ce qui est passe
 * pendant la coupure.
 */
export function useQuizChannel(
    channelName: string,
    handlers: Handlers,
): { connected: boolean } {
    const [connected, setConnected] = useState(true);
    const handlersRef = useRef(handlers);

    useEffect(() => {
        handlersRef.current = handlers;
    });

    useEffect(() => {
        const client = echo();
        const channel = client.channel(channelName);
        const connection = client.connector.pusher.connection;

        channel.listen('.quiz.state', (state: QuizState) =>
            handlersRef.current.onState(state),
        );
        channel.listen(
            '.quiz.answers',
            (payload: { questionId: number; count: number }) =>
                handlersRef.current.onAnswers?.(
                    payload.questionId,
                    payload.count,
                ),
        );

        channel.listen('.quiz.players', (payload: { count: number }) =>
            handlersRef.current.onPlayers?.(payload.count),
        );

        const onChange = ({ current }: { current: string }) => {
            setConnected(current === 'connected');

            if (current === 'connected') {
                handlersRef.current.onConnected?.();
            }
        };

        connection.bind('state_change', onChange);

        return () => {
            connection.unbind('state_change', onChange);
            client.leaveChannel(channelName);
        };
    }, [channelName]);

    return { connected };
}
