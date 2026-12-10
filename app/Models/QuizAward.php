<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une place sur un podium annonce, d'une manche ou du jeu entier, avec la remise de son lot. Figee une
 * fois creee : ce qui a ete affiche a la salle reste vrai. Vit dans la base du locataire.
 *
 * @property int $id
 * @property int $quiz_id
 * @property int|null $quiz_round_id
 * @property string $scope
 * @property int $rank
 * @property int|null $quiz_player_id
 * @property int $points
 * @property int $total_ms
 * @property Carbon|null $handed_out_at
 * @property int|null $handed_out_by_user_id
 * @property-read Quiz $quiz
 * @property-read QuizRound|null $round
 * @property-read QuizPlayer|null $player
 */
#[Fillable(['quiz_id', 'quiz_round_id', 'scope', 'rank', 'quiz_player_id', 'points', 'total_ms', 'handed_out_at', 'handed_out_by_user_id'])]
class QuizAward extends Model
{
    /**
     * Le classement du jeu entier.
     */
    public const General = 'general';

    /**
     * Combien de places a chaque podium.
     */
    public const Places = 3;

    protected $dateFormat = 'Y-m-d H:i:s';

    public static function scopeForRound(int $roundId): string
    {
        return "round:{$roundId}";
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * @return BelongsTo<QuizRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(QuizRound::class, 'quiz_round_id');
    }

    /**
     * @return BelongsTo<QuizPlayer, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(QuizPlayer::class, 'quiz_player_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'points' => 'integer',
            'total_ms' => 'integer',
            'handed_out_at' => 'datetime',
        ];
    }
}
