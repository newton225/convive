<?php

namespace App\Models;

use App\Enums\BrandFile;
use App\Enums\EventStatus;
use App\Enums\RefundStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TicketModel;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Un evenement d'une organisation.
 *
 * @property int $id
 * @property string $name
 * @property string|null $subtitle
 * @property EventStatus $status
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $entry_opens_minutes_before
 * @property int|null $entry_grace_minutes
 * @property string|null $venue
 * @property string|null $venue_address
 * @property string|null $venue_map_url
 * @property string|null $primary_color
 * @property string|null $secondary_color
 * @property int $price_per_person
 * @property int $companion_limit
 * @property CarbonImmutable|null $registration_deadline
 * @property CarbonImmutable|null $purge_at
 * @property CarbonImmutable|null $seats_low_alerted_at
 * @property CarbonImmutable|null $purge_notice_sent_at
 * @property CarbonImmutable|null $ended_alerted_at
 * @property CarbonImmutable|null $registrations_closed_alerted_at
 * @property CarbonImmutable|null $invitations_send_at
 * @property int $hold_duration_minutes
 * @property string|null $public_token
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $announced_at
 * @property string|null $qr_public_key
 * @property string|null $qr_secret_key
 * @property int $qr_key_version
 * @property bool $reminder_j7_enabled
 * @property bool $reminder_j2_enabled
 * @property bool $reminder_j1_enabled
 * @property bool $reminder_day_of_enabled
 * @property bool $rule_scheduled_send
 * @property bool $rule_auto_seating
 * @property bool $rule_allow_without_proof
 * @property bool $rule_proof_legibility
 * @property bool $rule_purge_on_exhaustion
 * @property bool $rule_temporary_hold
 * @property bool $rule_phone_verification
 * @property bool $rule_show_remaining_seats
 * @property bool $seats_at_tables
 * @property bool $rule_bot_protection
 * @property bool $ticket_template_enabled
 * @property TicketModel|null $ticket_model
 * @property bool $ticket_element_logo
 * @property bool $ticket_element_stamp
 * @property bool $ticket_element_signature
 * @property bool $ticket_element_companions
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Collection<int, PaymentAccount> $paymentAccounts
 */
#[Fillable([
    'name', 'subtitle', 'starts_at', 'ends_at', 'entry_opens_minutes_before', 'entry_grace_minutes', 'venue', 'venue_address', 'venue_map_url', 'seats_at_tables',
    'primary_color', 'secondary_color',
    'price_per_person', 'companion_limit',
    'registration_deadline', 'purge_at', 'invitations_send_at', 'hold_duration_minutes',
    'reminder_j7_enabled', 'reminder_j2_enabled', 'reminder_j1_enabled', 'reminder_day_of_enabled',
    'rule_scheduled_send', 'rule_auto_seating', 'rule_allow_without_proof',
    'rule_proof_legibility', 'rule_purge_on_exhaustion', 'rule_temporary_hold', 'rule_phone_verification',
    'rule_show_remaining_seats', 'rule_bot_protection',
    'ticket_template_enabled', 'ticket_model', 'ticket_element_logo', 'ticket_element_stamp',
    'ticket_element_signature', 'ticket_element_companions',
])]
#[Hidden(['qr_secret_key'])]
class Event extends Model implements HasMedia
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    /**
     * Nom de la collection du visuel de l'evenement (README ecran 13). Un seul fichier, comme
     * les fichiers de marque de l'organisation : pas de catalogue ici, un evenement n'a qu'un
     * visuel.
     */
    public const VisualCollection = 'visual';

    /**
     * La video courte de presentation de l'evenement (decision du 2026-10-31), un seul fichier, affichee
     * sur le lien public quand elle existe. Disque `event_videos` : le serveur, ou Cloudflare R2.
     */
    public const PresentationVideoCollection = 'presentation_video';

    /**
     * Taille maximale d'une video de presentation, en kilo-octets (25 Mo, decision du 2026-10-31).
     */
    public const PresentationVideoMaxKilobytes = 25600;

    /**
     * Fixe le format plutot que de le demander a la connexion active (`getDateFormat()` sans
     * cette valeur appelle `getConnection()`) : ce modele vit dans la base du locataire, dont
     * la connexion nommee `tenant` est purgee des que la tenancy se termine (voir CLAUDE.md,
     * « Multi-locataire »). Un simple acces a un champ date sur une instance conservee au dela
     * de cette frontiere echouerait sinon, alors que SQLite (central comme locataire) utilise
     * ce format partout : la valeur ne varie jamais d'une connexion a l'autre.
     */
    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * Longueur du jeton du lien public, en octets avant encodage.
     *
     * Trente-deux octets : aucun identifiant sequentiel devinable dans une URL publique, et
     * de quoi rendre l'enumeration des evenements d'une organisation sans espoir.
     */
    public const PublicTokenBytes = 32;

    /**
     * Plafond d'accompagnateurs autorise par le produit (README 2.5).
     */
    public const MaximumCompanionLimit = 10;

    /**
     * Duree de reservation par defaut, en minutes (README 2.1).
     */
    public const DefaultHoldDurationMinutes = 10;

    /**
     * Minutes apres la fin pendant lesquelles un billet ouvre encore la porte (decision du
     * 2026-10-09), reglable par evenement.
     */
    public const DefaultEntryGraceMinutes = 30;

    /**
     * Le visuel de l'evenement (README ecran 13), un seul exemplaire. Le SVG est refuse comme
     * pour les fichiers de marque de l'organisation : il peut porter du script, et rien ne le
     * justifie pour une image (CLAUDE.md, « Fichiers de marque »).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::VisualCollection)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        // Une video ne se reencode pas ici : seul son vrai type est verifie a la validation
        // (`SaveEventVideoRequest`), et elle n'est jamais servie que par une URL signee expirante.
        $this->addMediaCollection(self::PresentationVideoCollection)
            ->singleFile()
            ->useDisk('event_videos')
            ->acceptsMimeTypes(['video/mp4', 'video/webm']);

        // Les fonds du billet propres a l'evenement, sous les memes noms que ceux de l'organisation.
        foreach (BrandFile::ticketBackgrounds() as $file) {
            $this->addMediaCollection($file->value)
                ->singleFile()
                ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
        }
    }

    /**
     * Les fonds du billet sont recadres des le depot, comme ceux de l'organisation (voir
     * `TenantBranding::registerMediaConversions()`).
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (BrandFile::ticketBackgrounds() as $file) {
            $crop = $file->crop();
            $conversion = $file->conversion();

            if ($crop === null || $conversion === null) {
                continue;
            }

            $this->addMediaConversion($conversion)
                ->performOnCollections($file->value)
                ->nonQueued()
                ->fit(Fit::Crop, $crop['width'], $crop['height']);
        }
    }

    /**
     * Get the ticket template that applies to this event : its own when it is enabled, the
     * organisation's otherwise (README ecran 15).
     *
     * @return array{model: TicketModel, elements: array{logo: bool, stamp: bool, signature: bool, companions: bool}}
     */
    public function ticketTemplate(TenantBranding $branding): array
    {
        $source = $this->ticket_template_enabled ? $this : $branding;

        return [
            'model' => $source->ticket_model ?? $branding->ticket_model,
            'elements' => [
                'logo' => $source->ticket_element_logo,
                'stamp' => $source->ticket_element_stamp,
                'signature' => $source->ticket_element_signature,
                'companions' => $source->ticket_element_companions,
            ],
        ];
    }

    /**
     * Get the cropped ticket background that applies to this event : its own when its template
     * is enabled and it has one, the organisation's otherwise. Null without any.
     */
    public function ticketBackgroundMedia(BrandFile $file, TenantBranding $branding): ?Media
    {
        $conversion = $file->conversion();
        $own = $this->ticket_template_enabled ? $this->getFirstMedia($file->value) : null;
        $media = $own ?? $branding->getFirstMedia($file->value);

        return $media instanceof Media && $conversion !== null && $media->hasGeneratedConversion($conversion)
            ? $media
            : null;
    }

    /**
     * Get a signed, expiring URL for this event's own ticket background, cropped, or null.
     */
    public function ownTicketBackgroundUrl(BrandFile $file, int $minutes = 30): ?string
    {
        $media = $this->getFirstMedia($file->value);
        $conversion = $file->conversion();

        return $media instanceof Media && $conversion !== null && $media->hasGeneratedConversion($conversion)
            ? $media->getTemporaryUrl(now()->addMinutes($minutes), $conversion)
            : null;
    }

    /**
     * Get a signed, expiring URL for the event's visual, or null when it is not set.
     */
    public function visualUrl(int $minutes = 30): ?string
    {
        $media = $this->getFirstMedia(self::VisualCollection);

        return $media instanceof Media
            ? $media->getTemporaryUrl(now()->addMinutes($minutes))
            : null;
    }

    /**
     * Get a signed, expiring URL for the event's presentation video, or null when it has none. Deux heures :
     * assez pour une page restee ouverte, la lecture demandant le fichier a la volee.
     */
    public function presentationVideoUrl(int $minutes = 120): ?string
    {
        $media = $this->getFirstMedia(self::PresentationVideoCollection);

        return $media instanceof Media
            ? $media->getTemporaryUrl(now()->addMinutes($minutes))
            : null;
    }

    /**
     * The size in bytes of the event's presentation video, or null when it has none.
     */
    public function presentationVideoSize(): ?int
    {
        $media = $this->getFirstMedia(self::PresentationVideoCollection);

        return $media instanceof Media ? $media->size : null;
    }

    /**
     * Get the colours to apply on this event's public page, falling back to the organisation's
     * brand colours when the event does not override them.
     *
     * @return array{primary: string, secondary: string}
     */
    public function colors(): array
    {
        $tenantColors = Tenant::current()?->brandingOrCreate()->colors() ?? [
            'primary' => TenantBranding::DefaultPrimaryColor,
            'secondary' => TenantBranding::DefaultSecondaryColor,
        ];

        return [
            'primary' => $this->primary_color ?? $tenantColors['primary'],
            'secondary' => $this->secondary_color ?? $tenantColors['secondary'],
        ];
    }

    /**
     * Get the quiz game of this event, if one was prepared. Never its rehearsal.
     *
     * @return HasOne<Quiz, $this>
     */
    public function quiz(): HasOne
    {
        return $this->hasOne(Quiz::class)->where('is_rehearsal', false);
    }

    /**
     * Get the payment accounts offered for this event.
     *
     * @return BelongsToMany<PaymentAccount, $this>
     */
    public function paymentAccounts(): BelongsToMany
    {
        return $this->belongsToMany(PaymentAccount::class);
    }

    /**
     * Get the price categories of the event, in the order the organiser set (decision du
     * 2026-10-07).
     *
     * @return HasMany<EventPriceCategory, $this>
     */
    public function priceCategories(): HasMany
    {
        return $this->hasMany(EventPriceCategory::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Get the registrations made for this event.
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * @return HasMany<SeatingTable, $this>
     */
    public function seatingTables(): HasMany
    {
        return $this->hasMany(SeatingTable::class);
    }

    /**
     * Determine whether the guests are seated at tables. Sans table (un rassemblement en plein
     * air, decision du 2026-10-08), personne n'est assis nulle part : le plan ne porte qu'une table
     * interne, qui donne la capacite.
     */
    public function seatsAtTables(): bool
    {
        return (bool) $this->seats_at_tables;
    }

    /**
     * Get the total number of seats, derived from the room plan.
     *
     * La capacite ne se saisit pas : c'est le plan de salle qui fait foi le jour J. Les tables
     * n'ont pas toutes le meme nombre de places (decision du 2026-09-29) : on additionne celles de
     * chaque table. Un evenement sans table n'a aucune place.
     */
    public function capacity(): int
    {
        return $this->exists ? (int) $this->seatingTables()->sum('capacity') : 0;
    }

    /**
     * Get the amount owed for a registration with the given number of companions.
     *
     * Montant du = tarif par personne x (1 + accompagnateurs). Voir README 2.5.
     */
    public function amountFor(int $companions): int
    {
        return $this->price_per_person * (1 + $companions);
    }

    /**
     * Get the number of seats currently occupied : confirmed registrations, plus held ones
     * whose countdown has not expired (README 2.2). Sums `party_size`, not registration count :
     * un accompagnateur occupe une place comme le participant.
     */
    public function occupiedSeats(): int
    {
        return (int) $this->registrations()->occupyingSeats()->sum('party_size');
    }

    /**
     * Get the number of seats held by confirmed registrations alone.
     *
     * Sert le second declencheur de purge (README 2.4) : capacite atteinte par les seules
     * confirmees, sans attendre l'echeance.
     */
    public function confirmedSeats(): int
    {
        return (int) $this->registrations()
            ->where('status', RegistrationStatus::Confirmed)
            ->sum('party_size');
    }

    /**
     * Get the amount collected so far, in francs CFA : every validated proof, cancelled
     * registrations included (README 2.11).
     *
     * Une inscription n'est confirmee qu'apres validation de sa preuve : c'est ce que
     * l'organisation a effectivement verifie avoir recu (README 1, aucun encaissement dans
     * l'application). Une annulation ne fait pas disparaitre l'argent recu : il reste encaisse,
     * et ce qui en est rendu se lit dans `paymentTotals()`. Le sort du paiement n'est pose que sur
     * une inscription annulee apres validation, d'ou le critere.
     */
    public function collectedAmount(): int
    {
        return (int) $this->registrations()
            ->where(fn ($query) => $query
                ->where('status', RegistrationStatus::Confirmed)
                ->orWhereNotNull('refund_status'))
            ->sum('amount_due');
    }

    /**
     * Get what happened to the money of this event (README 2.11), in francs CFA.
     *
     * « Rembourse » compte tout ce qui est sorti du compte pour une inscription remboursee, frais
     * compris : l'invite a recu le montant paye moins les frais, l'operateur a preleve les frais.
     * Le net est donc ce qui reste reellement a l'organisation.
     *
     * @return array{collected: int, refunded: int, fees: int, due: int, net: int}
     */
    public function paymentTotals(): array
    {
        $refunds = $this->registrations()
            ->whereNotNull('refund_status')
            ->get(['refund_status', 'amount_due', 'refund_fee']);

        $refunded = $refunds->where('refund_status', RefundStatus::Refunded);
        $collected = $this->collectedAmount();
        $refundedAmount = (int) $refunded->sum('amount_due');

        return [
            'collected' => $collected,
            'refunded' => $refundedAmount,
            'fees' => (int) $refunded->sum('refund_fee'),
            'due' => (int) $refunds->where('refund_status', RefundStatus::Due)->sum('amount_due'),
            'net' => $collected - $refundedAmount,
        ];
    }

    /**
     * Get the seats still available to a guest.
     *
     * Places disponibles = capacite - places CONFIRMED - places HELD non expirees (README 2.2).
     */
    public function remainingSeats(): int
    {
        return max(0, $this->capacity() - $this->occupiedSeats());
    }

    /**
     * Le nombre de places restantes tel qu'un invite peut le voir : null quand l'organisateur a
     * choisi de le taire (le defaut). Ne jamais envoyer `remainingSeats()` a une page publique sans
     * passer par ici : masquer seulement a l'ecran laisserait le chiffre lisible dans la page.
     */
    public function publicRemainingSeats(): ?int
    {
        return $this->rule_show_remaining_seats ? $this->remainingSeats() : null;
    }

    /**
     * Determine whether the event is full.
     *
     * « Complet » n'est pas un statut stocke : il se calcule, sinon il faudrait que quelqu'un
     * pense a le mettre a jour.
     */
    public function isFull(): bool
    {
        return $this->remainingSeats() === 0;
    }

    /**
     * Determine whether a guest may still register.
     */
    public function acceptsRegistrations(): bool
    {
        return $this->status->acceptsRegistrations()
            && ! $this->isFull()
            && ! $this->hasEnded()
            && ! $this->registrationDeadlineHasPassed()
            && ! (Tenant::current()?->isSuspended() ?? false);
    }

    /**
     * Determine whether the registration deadline has passed.
     */
    public function registrationDeadlineHasPassed(): bool
    {
        return $this->registration_deadline !== null
            && $this->registration_deadline->isPast();
    }

    /**
     * Get the public address of the event, under the subdomain of its organisation.
     *
     * Le schema et le port viennent de `app.url`, pas du domaine des liens publics : ce
     * dernier n'est qu'un hote, compare tel quel au header Host par `Route::domain()`.
     */
    public function publicUrl(): ?string
    {
        $tenant = Tenant::current();

        if ($this->public_token === null || $tenant?->subdomain === null) {
            return null;
        }

        $appUrl = parse_url((string) config('app.url'));
        $scheme = $appUrl['scheme'] ?? 'http';
        $port = isset($appUrl['port']) ? ':'.$appUrl['port'] : '';
        $domain = $tenant->subdomain.'.'.config('convive.public_domain');

        return "{$scheme}://{$domain}{$port}/e/{$this->public_token}";
    }

    /**
     * Determine whether the event may be published on a public link.
     *
     * L'identite legale de l'organisation en fait partie : un recu emis sans raison sociale n'a
     * aucune valeur.
     */
    public function isReadyToPublish(): bool
    {
        return $this->missingBeforePublishing() === [];
    }

    /**
     * Get what the event still lacks before it can be published : `organisation`, `capacity`,
     * `date`, `date_past`, `venue`, `payment_account`.
     *
     * Le lieu et une date a venir en font partie (decision du proprietaire du projet, 2026-10-07) :
     * un lien public sans lieu ne dit pas ou venir, une date passee n'a plus d'invites a accueillir.
     *
     * @return array<int, string>
     */
    public function missingBeforePublishing(): array
    {
        return array_keys(array_filter([
            'organisation' => ! (Tenant::current()?->isReadyToPublish() ?? false),
            // Sans table, c'est le nombre de places qui manque, pas un plan de salle.
            ($this->seats_at_tables ? 'capacity' : 'seats') => $this->capacity() <= 0,
            'date' => $this->starts_at === null,
            'date_past' => $this->starts_at !== null && $this->starts_at->isPast(),
            'venue' => blank($this->venue),
            // Un evenement gratuit n'a rien a faire verser : aucun compte exige.
            'payment_account' => ! $this->isFree() && ! $this->paymentAccounts()->publiclyVisible()->exists(),
        ]));
    }

    /**
     * Get what the event still lacks before it can be announced on the product site's showcase :
     * `not_published`, `closed`, `past`.
     *
     * La vitrine est une page commerciale (decision du 2026-10-07) : seulement des evenements
     * publies, ouverts, a venir et dont les inscriptions ne sont pas closes (`showcaseUntil()`). Un visuel n'est pas exige (decision du 2026-10-08) : sans lui, la
     * carte dessine une affiche a partir du titre et de la date.
     *
     * @return array<int, string>
     */
    public function missingBeforeAnnouncing(): array
    {
        return array_keys(array_filter([
            'not_published' => ! $this->isPublished(),
            'closed' => $this->status === EventStatus::Closed,
            'past' => $this->showcaseUntil()?->isPast() ?? true,
        ]));
    }

    /**
     * Determine whether the event is free : every price category at 0 (decision du 2026-10-07).
     * Aucun compte de versement n'est alors exige pour publier. Sans categorie (cas d'avant leur
     * creation), le tarif unique de l'evenement decide.
     */
    public function isFree(): bool
    {
        if (! $this->priceCategories()->exists()) {
            return (int) $this->price_per_person === 0;
        }

        return ! $this->priceCategories()->where('price', '>', 0)->exists();
    }

    /**
     * Determine whether a public link has ever been handed out.
     *
     * Des qu'un lien est distribue, le sous-domaine de l'organisation se fige : le changer
     * casserait des liens deja entre les mains des invites.
     */
    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * Determine whether this event is announced on the product site's showcase (CLAUDE.md,
     * « Annonce sur le site produit »).
     *
     * Independant de la cloture : retirer l'annonce reste possible a tout moment, y compris
     * apres publication, et cloturer un evenement ne le retire pas de la vitrine tout seul.
     * L'organisateur garde la main sur sa visibilite.
     */
    public function isAnnounced(): bool
    {
        return $this->announced_at !== null;
    }

    /**
     * Give the event its public token, once.
     *
     * Le jeton ne tourne pas : il est l'adresse de l'evenement pour tous ceux qui l'ont recue.
     */
    public function ensurePublicToken(): string
    {
        if ($this->public_token === null) {
            $this->public_token = Str::random(self::PublicTokenBytes * 2);
            $this->save();
        }

        return $this->public_token;
    }

    /**
     * Get (creating on first use) the Ed25519 key pair that signs this event's tickets
     * (README 2.8, SECURITY.md C2).
     *
     * Generee paresseusement, comme `public_token` : le plan de salle et la date peuvent encore
     * changer avant le premier billet emis, la cle n'a pas besoin d'exister avant.
     *
     * `qr_secret_key` chiffree au repos (voir `casts()`) : un palliatif honnete en attendant le
     * KMS ou le HSM que SECURITY.md demande pour la production (voir la migration qui pose ces
     * colonnes), pas une pretention a l'egaler.
     *
     * @return array{public: string, secret: string, version: int}
     */
    public function ensureSigningKeyPair(): array
    {
        if ($this->qr_public_key === null || $this->qr_secret_key === null) {
            $keyPair = sodium_crypto_sign_keypair();

            $this->qr_public_key = base64_encode(sodium_crypto_sign_publickey($keyPair));
            $this->qr_secret_key = base64_encode(sodium_crypto_sign_secretkey($keyPair));
            $this->save();
        }

        return [
            'public' => $this->qr_public_key,
            'secret' => $this->qr_secret_key,
            'version' => $this->qr_key_version,
        ];
    }

    /**
     * Get the moment after which this event's tickets stop granting entry (SECURITY.md C2), or
     * null while the event has no date. La fin de l'evenement quand elle est donnee, sinon le
     * debut plus la duree de validite par defaut.
     */
    public function ticketValidUntil(): ?CarbonImmutable
    {
        $end = $this->ends_at
            ?? $this->starts_at?->addHours((int) config('convive.tickets.valid_hours_after_start'));

        return $end?->addMinutes($this->entryGraceMinutes());
    }

    /**
     * Get the moment before which a ticket does not open the door yet, or null when the
     * organiser sets no limit (decision du 2026-10-09). Compte a partir du debut de l'evenement.
     */
    public function ticketValidFrom(): ?CarbonImmutable
    {
        if ($this->entry_opens_minutes_before === null) {
            return null;
        }

        return $this->starts_at?->subMinutes($this->entry_opens_minutes_before);
    }

    /**
     * Minutes during which a ticket still opens the door after the end of the event.
     */
    public function entryGraceMinutes(): int
    {
        return $this->entry_grace_minutes ?? self::DefaultEntryGraceMinutes;
    }

    /**
     * L'instant ou l'evenement est fini : sa fin, ou son debut quand aucune fin n'est donnee.
     */
    public function endsOrStartsAt(): ?CarbonImmutable
    {
        return $this->ends_at ?? $this->starts_at;
    }

    /**
     * Get the moment the event leaves the product site's showcase (decision du 2026-10-12) : la
     * fin de l'evenement (son debut quand elle manque) ou la date limite des inscriptions, la
     * premiere des deux. La vitrine invite a s'inscrire : une fois les inscriptions closes, elle
     * n'a plus rien a proposer. L'evenement reste joignable par son lien direct.
     */
    public function showcaseUntil(): ?CarbonImmutable
    {
        $moments = array_filter([$this->endsOrStartsAt(), $this->registration_deadline]);

        return $moments === [] ? null : min($moments);
    }

    /**
     * Determine whether the event is over : sa fin est passee, ou son debut quand elle manque.
     */
    public function hasEnded(): bool
    {
        return $this->endsOrStartsAt()?->isPast() ?? false;
    }

    /**
     * The status the screens show (decision du 2026-10-25) : calcule, jamais stocke, comme « Complet ».
     * Un evenement publie est « En cours » entre son debut et sa fin, « Termine » une fois sa fin passee,
     * sans que personne ait a le cloturer. Le statut stocke ne change pas : la cloture reste un geste de
     * l'equipe, elle invalide les billets, et la tolerance d'entree apres la fin continue de courir.
     */
    public function displayStatus(): EventStatus
    {
        if ($this->status !== EventStatus::Open && $this->status !== EventStatus::Ongoing) {
            return $this->status;
        }

        if ($this->hasEnded()) {
            return EventStatus::Closed;
        }

        return $this->starts_at?->isPast() ? EventStatus::Ongoing : $this->status;
    }

    /**
     * Scope the query to the events that are over for the screens : closed by hand, or published and
     * past their end (their start when no end is given). Le miroir SQL de `displayStatus()`.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeFinished(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', EventStatus::Closed)
            ->orWhere(fn (Builder $over) => $over
                ->whereIn('status', [EventStatus::Open, EventStatus::Ongoing])
                ->whereRaw('COALESCE(ends_at, starts_at) <= ?', [now()->format('Y-m-d H:i:s')])));
    }

    /**
     * Replace this event's signing key pair, invalidating every QR token signed so far
     * (SECURITY.md C2, rotation after a suspected leak).
     */
    public function rotateSigningKeyPair(): void
    {
        $keyPair = sodium_crypto_sign_keypair();

        $this->qr_public_key = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $this->qr_secret_key = base64_encode(sodium_crypto_sign_secretkey($keyPair));
        $this->qr_key_version++;
        $this->save();
    }

    /**
     * Scope the query to the events whose public link answers.
     *
     * @param  Builder<Event>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /**
     * Scope the query to the events that cost something : au moins un tarif au-dessus de 0, ou, sans
     * categorie (cas d'avant leur creation), un tarif unique non nul. Le miroir de `isFree()`, pour
     * une requete sur plusieurs evenements.
     *
     * @param  Builder<Event>  $query
     */
    public function scopePaid(Builder $query): void
    {
        $query->where(fn (Builder $paid) => $paid
            ->whereHas('priceCategories', fn (Builder $categories) => $categories->where('price', '>', 0))
            ->orWhere(fn (Builder $legacy) => $legacy
                ->whereDoesntHave('priceCategories')
                ->where('price_per_person', '>', 0)));
    }

    /**
     * Scope the query to the events whose doors may open today : published, not closed, and either
     * starting today or already running (a soiree begun the day before stays reachable after
     * midnight).
     *
     * @param  Builder<Event>  $query
     */
    public function scopeCheckInToday(Builder $query): void
    {
        $query->published()
            ->where('status', '!=', EventStatus::Closed)
            ->where(fn (Builder $query) => $query
                ->where('status', EventStatus::Ongoing)
                ->orWhereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()]));
    }

    /**
     * Scope the query to the order the operator expects on the event list.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw('starts_at is null')->orderByDesc('starts_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'entry_opens_minutes_before' => 'integer',
            'entry_grace_minutes' => 'integer',
            'registration_deadline' => 'datetime',
            'purge_at' => 'datetime',
            'seats_low_alerted_at' => 'datetime',
            'purge_notice_sent_at' => 'datetime',
            'ended_alerted_at' => 'datetime',
            'registrations_closed_alerted_at' => 'datetime',
            'invitations_send_at' => 'datetime',
            'published_at' => 'datetime',
            'announced_at' => 'datetime',
            'price_per_person' => 'integer',
            'companion_limit' => 'integer',
            'hold_duration_minutes' => 'integer',
            'qr_secret_key' => 'encrypted',
            'qr_key_version' => 'integer',
            'reminder_j7_enabled' => 'boolean',
            'reminder_j2_enabled' => 'boolean',
            'reminder_j1_enabled' => 'boolean',
            'reminder_day_of_enabled' => 'boolean',
            'rule_scheduled_send' => 'boolean',
            'rule_auto_seating' => 'boolean',
            'rule_allow_without_proof' => 'boolean',
            'rule_proof_legibility' => 'boolean',
            'rule_purge_on_exhaustion' => 'boolean',
            'rule_temporary_hold' => 'boolean',
            'rule_phone_verification' => 'boolean',
            'rule_show_remaining_seats' => 'boolean',
            'rule_bot_protection' => 'boolean',
            'seats_at_tables' => 'boolean',
            'ticket_template_enabled' => 'boolean',
            'ticket_model' => TicketModel::class,
            'ticket_element_logo' => 'boolean',
            'ticket_element_stamp' => 'boolean',
            'ticket_element_signature' => 'boolean',
            'ticket_element_companions' => 'boolean',
        ];
    }
}
