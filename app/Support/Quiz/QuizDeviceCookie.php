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
 * La partie d'essai a son propre cookie, limite a son adresse : jouer l'essai ne delie jamais le
 * telephone de son vrai billet.
 */
final class QuizDeviceCookie
{
    public const Name = 'convive_quiz';

    public const RehearsalName = 'convive_quiz_trial';

    public const LifetimeMinutes = 60 * 24;

    /**
     * Find the player this phone is bound to, or null when the cookie is absent, unknown or released.
     */
    public static function player(Request $request, Quiz $quiz): ?QuizPlayer
    {
        $token = $request->cookie(self::name($quiz));

        if (! is_string($token) || $token === '') {
            return null;
        }

        return QuizPlayer::with('ticket.registration')
            ->where('quiz_id', $quiz->id)
            ->where('device_token_hash', QuizPlayer::hashToken($token))
            ->first();
    }

    /**
     * Build the cookie carrying the device token, scoped to this event's game or to its rehearsal.
     */
    public static function make(Event $event, string $token, ?Quiz $quiz = null): SymfonyCookie
    {
        return Cookie::make(
            $quiz === null ? self::Name : self::name($quiz),
            $token,
            self::LifetimeMinutes,
            path: self::path($event, $quiz),
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        );
    }

    public static function name(Quiz $quiz): string
    {
        return $quiz->is_rehearsal ? self::RehearsalName : self::Name;
    }

    public static function path(Event $event, ?Quiz $quiz = null): string
    {
        return $quiz?->is_rehearsal
            ? "/e/{$event->public_token}/quiz/trial/{$quiz->rehearsal_code}"
            : "/e/{$event->public_token}/quiz";
    }
}
