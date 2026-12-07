<?php

namespace App\Models;

use Database\Factories\QuizDrawFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Le tirage d'une question : un gagnant, ou personne quand aucune reponse n'etait juste (le lot
 * reste a l'organisation, aucun report).
 *
 * @property int $id
 * @property int $quiz_question_id
 * @property int|null $winner_player_id
 * @property int $eligible_count
 * @property int $drawn_by_user_id
 * @property Carbon $drawn_at
 * @property Carbon|null $handed_out_at
 * @property int|null $handed_out_by_user_id
 * @property-read QuizQuestion $question
 * @property-read QuizPlayer|null $winner
 */
#[Fillable(['quiz_question_id', 'winner_player_id', 'eligible_count', 'drawn_by_user_id', 'drawn_at', 'handed_out_at', 'handed_out_by_user_id'])]
class QuizDraw extends Model
{
    /** @use HasFactory<QuizDrawFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * @return BelongsTo<QuizQuestion, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class, 'quiz_question_id');
    }

    /**
     * @return BelongsTo<QuizPlayer, $this>
     */
    public function winner(): BelongsTo
    {
        return $this->belongsTo(QuizPlayer::class, 'winner_player_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'drawn_at' => 'datetime',
            'handed_out_at' => 'datetime',
        ];
    }
}
