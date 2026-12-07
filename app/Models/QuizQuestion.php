<?php

namespace App\Models;

use App\Enums\QuizQuestionType;
use Database\Factories\QuizQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Une question du jeu. Une fois jouee (`played_at`), elle ne change plus : le journal du tirage
 * doit rester vrai.
 *
 * @property int $id
 * @property int $quiz_round_id
 * @property int $position
 * @property QuizQuestionType $type
 * @property string $prompt
 * @property int $duration_seconds
 * @property Carbon|null $played_at
 * @property-read QuizRound $round
 */
#[Fillable(['quiz_round_id', 'position', 'type', 'prompt', 'duration_seconds', 'played_at'])]
class QuizQuestion extends Model
{
    /** @use HasFactory<QuizQuestionFactory> */
    use HasFactory;

    public const DefaultDuration = 20;

    public const MinDuration = 5;

    public const MaxDuration = 120;

    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * Get the form under which two prompts are the same question (decision du 2026-12-07, pas de
     * doublon dans un jeu) : sans casse, accents, espaces ni ponctuation.
     */
    public static function promptKey(string $prompt): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($prompt)));
    }

    /**
     * Determine whether the question has already been played.
     */
    public function isPlayed(): bool
    {
        return $this->played_at !== null;
    }

    /**
     * Get the identifiers of the correct options, sorted.
     *
     * @return array<int, int>
     */
    public function correctOptionIds(): array
    {
        $ids = $this->options->where('is_correct', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        sort($ids);

        return $ids;
    }

    /**
     * Determine whether a selection is exactly the set of correct options (tout ou rien).
     *
     * @param  array<int, int>  $optionIds
     */
    public function isCorrectSelection(array $optionIds): bool
    {
        $selected = array_values(array_unique(array_map('intval', $optionIds)));
        sort($selected);

        return $selected !== [] && $selected === $this->correctOptionIds();
    }

    /**
     * @return BelongsTo<QuizRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(QuizRound::class, 'quiz_round_id');
    }

    /**
     * @return HasMany<QuizOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(QuizOption::class)->orderBy('position');
    }

    /**
     * @return HasMany<QuizAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    /**
     * @return HasOne<QuizDraw, $this>
     */
    public function draw(): HasOne
    {
        return $this->hasOne(QuizDraw::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuizQuestionType::class,
            'duration_seconds' => 'integer',
            'played_at' => 'datetime',
        ];
    }
}
