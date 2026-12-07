<?php

namespace App\Models;

use Database\Factories\QuizRoundFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une manche du jeu : un groupe de questions jouees a la suite.
 *
 * @property int $id
 * @property int $quiz_id
 * @property string $name
 * @property int $position
 * @property-read Quiz $quiz
 */
#[Fillable(['quiz_id', 'name', 'position'])]
class QuizRound extends Model
{
    /** @use HasFactory<QuizRoundFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * @return HasMany<QuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    /**
     * Determine whether one of its questions has already been played.
     */
    public function hasPlayedQuestions(): bool
    {
        return $this->questions()->whereNotNull('played_at')->exists();
    }
}
