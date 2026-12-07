<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Tenant;
use App\Models\Ticket;

/**
 * Retrouve le billet que designe un jeton signe (SECURITY.md C2) : signature Ed25519, organisation,
 * evenement, version de cle et echeance. Extrait de `ScanTicket` pour servir aussi au jeu de
 * questions (un billet imprime scanne par le telephone de l'invite), sans changer le scan.
 */
final class TicketResolver
{
    /**
     * Resolve the token to a real, previously issued ticket of this event, or null when the
     * signature, the tenant or the event do not match.
     */
    public static function fromToken(Event $event, string $token): ?Ticket
    {
        if ($event->qr_public_key === null) {
            return null;
        }

        $payload = TicketToken::verify($token, $event->qr_public_key);

        if ($payload === null) {
            return null;
        }

        if (($payload['tenant_id'] ?? null) !== Tenant::current()?->id
            || ($payload['event_id'] ?? null) !== $event->id
            || ($payload['key_version'] ?? null) !== $event->qr_key_version
            || self::expired($event, $payload['not_after'] ?? null)) {
            return null;
        }

        return Ticket::where('registration_id', $payload['registration_id'] ?? null)
            ->where('nonce', $payload['nonce'] ?? null)
            ->first();
    }

    /**
     * Determine whether the token's deadline has passed (SECURITY.md C2).
     *
     * La plus tardive des deux echeances fait foi : celle signee dans le jeton, et celle que la
     * date actuelle de l'evenement donnerait. Un billet telecharge avant un report garde sinon
     * l'ancienne echeance et serait refuse a la porte le nouveau jour.
     */
    private static function expired(Event $event, mixed $notAfter): bool
    {
        $deadlines = array_filter([
            is_int($notAfter) ? $notAfter : null,
            $event->ticketValidUntil()?->getTimestamp(),
        ]);

        return $deadlines !== [] && now()->getTimestamp() > max($deadlines);
    }
}
