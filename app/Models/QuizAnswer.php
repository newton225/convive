<?php

namespace App\Models;

use Database\Factories\QuizAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * La reponse d'un joueur a une question, corrigee au serveur a la reception.
 *
 * @property int $id
 * @property int $quiz_player_id
 * @property int $quiz_question_id
 * @property array<int, int> $selected_option_ids
 * @property bool $is_correct
 * @property Carbon $received_at
 * @property int|null $response_ms
 * @property-read QuizPlayer $player
 */
#[Fillable(['quiz_player_id', 'quiz_question_id', 'selected_option_ids', 'is_correct', 'received_at', 'response_ms'])]
class QuizAnswer extends Model
{
    /** @use HasFactory<QuizAnswerFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * @return BelongsTo<QuizPlayer, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(QuizPlayer::class, 'quiz_player_id');
    }

    /**
     * @return BelongsTo<QuizQuestion, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class, 'quiz_question_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'is_correct' => 'boolean',
            'received_at' => 'datetime',
        ];
    }
}
