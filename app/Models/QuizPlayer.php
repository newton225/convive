<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use Database\Factories\QuizPlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un billet qui joue, lie a un telephone par l'empreinte de son jeton d'appareil. Le jeton en
 * clair ne vit que dans le cookie du telephone. Dans une partie d'essai, le joueur n'a pas de
 * billet, seulement le prenom qu'il a saisi.
 *
 * @property int $id
 * @property int $quiz_id
 * @property int|null $ticket_id
 * @property string|null $display_name
 * @property int|null $rehearsal_card_id
 * @property string|null $device_token_hash
 * @property Carbon $joined_at
 * @property Carbon|null $released_at
 * @property-read Ticket|null $ticket
 * @property-read Quiz $quiz
 */
#[Fillable(['quiz_id', 'ticket_id', 'display_name', 'rehearsal_card_id', 'device_token_hash', 'joined_at', 'released_at'])]
class QuizPlayer extends Model
{
    /** @use HasFactory<QuizPlayerFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * Get the stored fingerprint of a device token.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Determine whether the ticket still belongs to a confirmed registration. Un joueur d'essai n'a pas de
     * billet : rien a verifier.
     */
    public function isStillConfirmed(): bool
    {
        return $this->ticket === null || $this->ticket->registration->status === RegistrationStatus::Confirmed;
    }

    /**
     * Get the name shown for this player : the ticket holder, or the first name typed in a rehearsal.
     */
    public function displayName(): string
    {
        return $this->ticket?->holderName() ?? (string) $this->display_name;
    }

    /**
     * Get the table of the player's registration, when seated.
     */
    public function tableNumber(): ?int
    {
        return $this->ticket?->registration->tableAssignment?->seatingTable?->number;
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return HasMany<QuizAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
