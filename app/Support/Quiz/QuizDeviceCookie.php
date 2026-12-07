<?php

namespace App\Support\Quiz;

use App\Models\Event;
use App\Models\Quiz;
use App\Models\QuizPlayer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Le cookie qui lie un telephone a son joueur (spec, « Telephone lie ») : httpOnly, limite au
 * chemin du jeu de l'evenement, garde le temps d'une soiree. Le serveur n'en garde que l'empreinte.
 */
final class QuizDeviceCookie
{
    public const Name = 'convive_quiz';

    public const LifetimeMinutes = 60 * 24;

    /**
     * Find the player this phone is bound to, or null when the cookie is absent, unknown or released.
     */
    public static function player(Request $request, Quiz $quiz): ?QuizPlayer
    {
        $token = $request->cookie(self::Name);

        if (! is_string($token) || $token === '') {
            return null;
        }

        return QuizPlayer::with('ticket.registration')
            ->where('quiz_id', $quiz->id)
            ->where('device_token_hash', QuizPlayer::hashToken($token))
            ->first();
    }

    /**
     * Build the cookie carrying the device token, scoped to this event's game.
     */
    public static function make(Event $event, string $token): SymfonyCookie
    {
        return Cookie::make(
            self::Name,
            $token,
            self::LifetimeMinutes,
            path: self::path($event),
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        );
    }

    public static function path(Event $event): string
    {
        return "/e/{$event->public_token}/quiz";
    }
}
