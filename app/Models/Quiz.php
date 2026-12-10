<?php

namespace App\Models;

use App\Enums\QuizPhase;
use App\Support\Quiz\QuizRanking;
use Carbon\CarbonInterface;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Le jeu de questions d'un evenement, et l'etat en direct de la partie. Vit dans la base du locataire.
 * Un evenement a un vrai jeu au plus, et a cote une partie d'essai au plus (`is_rehearsal`, decision du
 * 2026-12-07) : questions de demonstration, joueurs sans billet, rejointe par son code.
 *
 * @property int $id
 * @property int $event_id
 * @property bool $requires_arrival
 * @property bool $shuffle_questions
 * @property bool $is_rehearsal
 * @property string|null $rehearsal_code
 * @property string|null $rehearsal_source
 * @property QuizPhase $phase
 * @property int|null $current_question_id
 * @property Carbon|null $opened_at
 * @property int|null $question_opened_ms
 * @property Carbon|null $closes_at
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property-read Event $event
 * @property-read QuizQuestion|null $currentQuestion
 */
#[Fillable(['event_id', 'is_rehearsal', 'rehearsal_code', 'rehearsal_source', 'requires_arrival', 'shuffle_questions', 'phase', 'current_question_id', 'question_opened_ms', 'opened_at', 'closes_at', 'started_at', 'ended_at'])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory;

    /**
     * Secondes acceptees apres la fin du compte a rebours, pour le temps du reseau.
     */
    public const GraceSeconds = 2;

    /**
     * Combien d'heures apres la fin du jeu les joueurs revoient leurs resultats (decision du 2026-12-08).
     */
    public const ResultsVisibleHours = 3;

    /**
     * D'ou viennent les questions d'une partie d'essai.
     */
    public const SourceReal = 'real';

    public const SourceDemo = 'demo';

    public const MaxRehearsalCards = 50;

    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * Les valeurs par defaut de la migration, aussi sur le modele : un jeu cree a la premiere visite
     * (`forEvent`) n'est pas relu, sa phase serait nulle.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'requires_arrival' => true,
        'shuffle_questions' => false,
        'is_rehearsal' => false,
        'phase' => 'idle',
    ];

    /**
     * Get the quiz of the event, created on first use.
     */
    public static function forEvent(Event $event): self
    {
        return self::firstOrCreate(['event_id' => $event->id, 'is_rehearsal' => false]);
    }

    /**
     * Get the real quiz of the event, if one was prepared. Never the rehearsal.
     */
    public static function existingFor(Event $event): ?self
    {
        return self::where('event_id', $event->id)->where('is_rehearsal', false)->first();
    }

    /**
     * Get the rehearsal of the event, if one was prepared.
     */
    public static function rehearsalOf(Event $event): ?self
    {
        return self::where('event_id', $event->id)->where('is_rehearsal', true)->first();
    }

    /**
     * Get the broadcast channel name of this quiz, unique across organisations.
     */
    public function channelName(): string
    {
        return 'quiz.'.Tenant::current()?->id.'.'.$this->id;
    }

    /**
     * Determine whether an answer received now still counts for the open question.
     */
    public function acceptsAnswersAt(CarbonInterface $moment): bool
    {
        return in_array($this->phase, [QuizPhase::Open, QuizPhase::Closed], true)
            && $this->closes_at !== null
            && $moment->lessThanOrEqualTo($this->closes_at->copy()->addSeconds(self::GraceSeconds));
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<QuizRound, $this>
     */
    public function rounds(): HasMany
    {
        return $this->hasMany(QuizRound::class)->orderBy('position');
    }

    /**
     * @return HasManyThrough<QuizQuestion, QuizRound, $this>
     */
    public function questions(): HasManyThrough
    {
        return $this->hasManyThrough(QuizQuestion::class, QuizRound::class);
    }

    /**
     * @return HasMany<QuizPlayer, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(QuizPlayer::class);
    }

    /**
     * Determine whether players may still read their results : jeu termine depuis peu.
     */
    public function resultsAreVisible(): bool
    {
        return $this->phase === QuizPhase::Ended
            && $this->ended_at !== null
            && now()->lessThanOrEqualTo($this->ended_at->copy()->addHours(self::ResultsVisibleHours));
    }

    /**
     * Get the policy ability needed to host this quiz. Un essai fait des vraies questions montre les
     * reponses : il est reserve a qui prepare le jeu (decision du 2026-12-08).
     */
    public function hostingAbility(): string
    {
        return $this->is_rehearsal && $this->rehearsal_source === self::SourceReal ? 'manage' : 'host';
    }

    /**
     * @return HasMany<QuizRehearsalCard, $this>
     */
    public function rehearsalCards(): HasMany
    {
        return $this->hasMany(QuizRehearsalCard::class);
    }

    /**
     * Get how many phones are playing now : les billets liberes ne comptent plus.
     */
    public function joinedPlayerCount(): int
    {
        return $this->players()->whereNotNull('device_token_hash')->count();
    }

    /**
     * @return BelongsTo<QuizQuestion, $this>
     */
    public function currentQuestion(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class, 'current_question_id');
    }

    /**
     * Get the prompt keys of the questions of this quiz, one question set aside (the one being edited).
     *
     * @return array<int, string>
     */
    public function promptKeys(?int $exceptQuestionId = null): array
    {
        return $this->orderedQuestions()
            ->reject(fn (QuizQuestion $question) => $question->id === $exceptQuestionId)
            ->map(fn (QuizQuestion $question) => QuizQuestion::promptKey($question->prompt))
            ->values()
            ->all();
    }

    /**
     * What the host does next : « question », « podium » (la manche est finie), « ranking » (le classement
     * general), « end », ou rien pendant qu'une question attend sa reponse.
     */
    public function nextStep(): ?string
    {
        $left = $this->questions()->whereNull('played_at')->exists();

        return match ($this->phase) {
            QuizPhase::Idle => $left ? 'question' : null,
            QuizPhase::Revealed => $this->questions()
                ->where('quiz_questions.quiz_round_id', $this->currentQuestion?->quiz_round_id)
                ->whereNull('played_at')
                ->exists() ? 'question' : 'podium',
            QuizPhase::Podium => $left ? 'question' : (QuizRanking::playedRounds($this)->count() > 1 ? 'ranking' : 'end'),
            QuizPhase::Ranking => 'end',
            default => null,
        };
    }

    /**
     * @return HasMany<QuizAward, $this>
     */
    public function awards(): HasMany
    {
        return $this->hasMany(QuizAward::class);
    }

    /**
     * Pick the question to open next : the first round with something left to play, then its first
     * question, or one drawn at random when the quiz shuffles.
     */
    public function nextQuestion(): ?QuizQuestion
    {
        $left = $this->orderedQuestions()->reject(fn (QuizQuestion $question) => $question->isPlayed())->values();
        $first = $left->first();

        if ($first === null || ! $this->shuffle_questions) {
            return $first;
        }

        $round = $left->where('quiz_round_id', $first->quiz_round_id)->values();

        // Tire au serveur au moment de lancer : la suite n'est ecrite nulle part.
        return $round->get(random_int(0, $round->count() - 1));
    }

    /**
     * Get the questions as numbered to the room : the played ones in the order they were asked, then the
     * others as typed. Sans melange, c'est l'ordre saisi.
     *
     * @return Collection<int, QuizQuestion>
     */
    public function askedOrder(): Collection
    {
        [$played, $left] = $this->orderedQuestions()->partition(fn (QuizQuestion $question) => $question->isPlayed());

        return $played->sortBy('played_at')->concat($left)->values();
    }

    /**
     * Get the questions in playing order : round after round, question after question.
     *
     * @return Collection<int, QuizQuestion>
     */
    public function orderedQuestions(): Collection
    {
        return QuizQuestion::query()
            ->join('quiz_rounds', 'quiz_rounds.id', '=', 'quiz_questions.quiz_round_id')
            ->where('quiz_rounds.quiz_id', $this->id)
            ->orderBy('quiz_rounds.position')
            ->orderBy('quiz_questions.position')
            ->select('quiz_questions.*')
            ->get();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_arrival' => 'boolean',
            'shuffle_questions' => 'boolean',
            'is_rehearsal' => 'boolean',
            'phase' => QuizPhase::class,
            'opened_at' => 'datetime',
            'closes_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
