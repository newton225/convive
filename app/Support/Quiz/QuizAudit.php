<?php

namespace App\Support\Quiz;

use App\Enums\AuditLogType;
use App\Models\Event;
use App\Models\QuizQuestion;
use App\Models\User;

/**
 * Le journal de la preparation du jeu (decision du 2026-12-07) : chaque entree porte l'evenement, l'acteur,
 * et ce qui a change (`old` avant, `attributes` apres), comme le reste du journal d'audit.
 */
final class QuizAudit
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $old
     */
    public static function record(Event $event, ?User $actor, AuditLogType $type, array $attributes = [], array $old = []): void
    {
        $properties = array_filter(['old' => $old, 'attributes' => $attributes], fn (array $part) => $part !== []);

        activity()
            ->performedOn($event)
            ->causedBy($actor)
            ->withProperties($properties)
            ->log($type->value);
    }

    /**
     * Ce qu'il faut garder d'une question pour la reconnaitre dans le journal : sa manche, son enonce,
     * son type, sa duree et ses bonnes reponses.
     *
     * @return array<string, mixed>
     */
    public static function question(QuizQuestion $question): array
    {
        $question->loadMissing(['options', 'round']);

        return [
            'round' => $question->round->name,
            'prompt' => $question->prompt,
            'type' => $question->type->value,
            'duration_seconds' => $question->duration_seconds,
            'correct' => $question->options->where('is_correct', true)->pluck('label')->values()->all(),
        ];
    }
}
