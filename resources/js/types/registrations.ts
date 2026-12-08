import type {
    TicketCardData,
    TicketCardEvent,
    TicketDesign,
} from './ticket-template';
import type { PublicPriceCategory } from './events';

export type PublicRegistrationEvent = {
    name: string;
    pricePerPerson: number;
    priceCategories: PublicPriceCategory[];
    companionLimit: number;
    remainingSeats: number | null;
};

export type PublicRegistrationTenant = {
    displayName: string;
    colors: { primary: string; secondary: string };
    logoUrl: string | null;
};

export type PublicUnitOption = {
    id: number;
    name: string;
};

// Le tarif choisi par une personne, tel que l'invite le relit sur son dossier.
export type RegistrationPriceSummary = {
    name: string;
    price: number;
};

// Une ligne du detail par tarif : combien de personnes, a quel prix, pour quel sous-total.
export type RegistrationPriceLine = {
    name: string;
    price: number;
    count: number;
    subtotal: number;
};

export type RegistrationCompanionSummary = {
    name: string;
    unit: string;
    priceCategory: RegistrationPriceSummary | null;
};

// L'argent des dossiers du filtre actif (tous les dossiers, pas la page affichee) : ce qui est encaisse,
// ce qui attend une verification et le montant du au total, dossiers non payes compris.
export type RegistrationTotals = {
    collected: number;
    pending: number;
    due: number;
};

// Le motif d'un rejet de preuve, tel que l'organisation et l'invite le lisent.
export type ProofRejection = {
    reason: string;
    note: string | null;
};

export type RegistrationShowStatus =
    | 'draft'
    | 'held'
    | 'proof_submitted'
    | 'confirmed'
    | 'expired'
    | 'proof_rejected'
    | 'cancelled';

// Le billet d'un accompagnateur (README 2.8, un billet par personne), avec son lien individuel :
// null quand l'organisation n'a pas encore de sous-domaine pour le construire.
export type CompanionTicketPass = {
    id: number;
    name: string;
    unit: string;
    qrImage: string;
    shareUrl: string | null;
    // Ce billet seul en PDF, par son lien individuel ; null sans sous-domaine ni lien public.
    pdfUrl: string | null;
    card: TicketCardData;
};

export type TicketSummary = TicketDesign & {
    qrImage: string;
    card: TicketCardData;
    event: TicketCardEvent;
    passes: CompanionTicketPass[];
    tableNumber: number | null;
    // Tous les billets du groupe en un PDF (README 2.8), null sans sous-domaine ni lien public.
    pdfUrl: string | null;
    // Le lien de la carte, a s'envoyer par WhatsApp pour la retrouver ; null sans sous-domaine.
    cardUrl: string | null;
    // Le jeu de questions de l evenement, avec le billet de l invite ; nul sans jeu en cours ou a venir.
    quizUrl: string | null;
    quizRequiresArrival: boolean;
    quizEnded: boolean;
    scheduledSendAt: string | null;
};

// Le lien individuel d'un billet (`Public\TicketController`).
export type PublicTicketPass = {
    name: string;
    unit: string;
    // La personne qui invite cet accompagnateur ; null sur le billet de l'invite principal.
    host: { name: string; unit: string; reference: string | null } | null;
    qrImage: string;
    tableNumber: number | null;
    pdfUrl: string | null;
};

export type RegistrationShow = {
    // Reference de dossier lisible (« SP-2026-0008 »), affichage seulement.
    reference: string | null;
    name: string;
    phone: string;
    email: string | null;
    unit: string;
    priceCategory: RegistrationPriceSummary | null;
    breakdown: RegistrationPriceLine[];
    createdAt: string | null;
    amountDue: number;
    status: RegistrationShowStatus;
    heldUntil: string | null;
    rejection: ProofRejection | null;
    companions: RegistrationCompanionSummary[];
    ticket: TicketSummary | null;
};

// Une personne du dossier, pour la ligne qui se deplie dans la base d'inscrits : l'invite principal
// puis chaque accompagnateur. `entered` est nul tant qu'aucun billet n'existe (avant la validation).
export type RegistrationPerson = {
    name: string;
    unit: string;
    isGuest: boolean;
    priceCategory: RegistrationPriceSummary | null;
    entered: boolean | null;
};

export type RegistrationRow = {
    id: number;
    reference: string | null;
    name: string;
    phone: string;
    unit: string;
    partySize: number;
    amountDue: number;
    status: RegistrationShowStatus;
    statusLabel: string;
    // Peut etre purgee (non finalisee), et reservation dont le decompte tourne encore : la purger
    // peut couper un invite en train de payer.
    purgeable: boolean;
    holdActive: boolean;
    tableNumber: number | null;
    cancellationReason: string | null;
    rejection: ProofRejection | null;
    // Canal de la derniere preuve deposee, et heure du passage a l'entree (null tant qu'absent).
    channelLabel: string | null;
    // Capture de la derniere preuve, quel que soit le statut : null sans preuve, sans capture, ou
    // sans la permission de voir les preuves.
    receiptUrl: string | null;
    // Reference de transaction et heure du depot de cette meme preuve, pour la fiche de l'apercu.
    proofReference: string | null;
    proofSubmittedAt: string | null;
    enteredCount: number;
    enteredAt: string | null;
    cardSentAt: string | null;
    // Le service d'envoi a refuse le message (la file a echoue apres `cardSentAt`).
    cardFailedAt: string | null;
    // `whatsapp`, et `mail` quand l'invite a donne un courriel.
    cardChannels: string[];
    // Telechargements du billet par l'invite : combien, et le dernier (journal du dossier).
    ticketDownloads: number;
    ticketDownloadedAt: string | null;
    people: RegistrationPerson[];
    // Liens de la carte et des billets (README 2.7) : null sans la permission d'envoi, ou pour
    // une inscription qui n'est pas validee.
    card: RegistrationCard | null;
};

export type RegistrationCardPerson = {
    // Null pour l'invite principal : sa carte, qui donne acces a tout le groupe.
    ticketId: number | null;
    name: string;
    isHolder: boolean;
    phone: string | null;
    url: string | null;
    message: string | null;
};

export type RegistrationCard = {
    people: RegistrationCardPerson[];
};

// Sort du paiement d'une inscription annulee (README 2.11), `App\Enums\RefundStatus`.
export type RefundStatus = 'due' | 'refunded' | 'kept';

export type RefundChannelOption = {
    value: string;
    label: string;
};

export type RegistrationCancellation = {
    id: number;
    name: string;
    reference: string | null;
    phone: string;
    reason: string | null;
    cancelledAt: string | null;
    cancelledBy: string | null;
    // Nuls tant que l'inscription n'avait rien encaisse au moment de l'annulation.
    amountPaid: number | null;
    refundStatus: RefundStatus | null;
    refundStatusLabel: string | null;
    refundChannelLabel: string | null;
    refundedOn: string | null;
    refundFee: number | null;
    netRefund: number | null;
    refundReference: string | null;
    refundKeptReason: string | null;
};

// Les inscrits confirmes de l'evenement : combien ont telecharge leur billet, combien ne l'ont jamais fait.
export type TicketDownloadStats = {
    confirmed: number;
    downloaded: number;
    never: number;
};

// Les inscrits confirmes d'une unite : dossiers dont l'invite principal en est, et personnes en tout.
export type UnitStats = {
    id: number;
    name: string;
    registrations: number;
    people: number;
};

export type RegistrationsFilters = {
    search: string | null;
    status: string | null;
    // Identifiant d'une unite.
    unit: string | null;
    // `downloaded` ou `never_downloaded`.
    ticket: string | null;
    // Parametre `sort` de spatie/laravel-query-builder : `name`, `-amount_due`...
    sort: string | null;
};

export type RegistrationsMeta = {
    currentPage: number;
    lastPage: number;
    total: number;
};

export type PublicPaymentAccount = {
    id: number;
    label: string;
    channelLabel: string | null;
    requiresReference: boolean;
    accountNumber: string | null;
    holderName: string | null;
    instructions: string | null;
};

// Un fait de l'historique d'un dossier : fait de l'invite ou du systeme, ou geste de l'equipe.
export type RegistrationHistoryEntry = {
    key: string;
    kind: 'guest' | 'system' | 'team';
    label: string;
    detail: string | null;
    actor: string;
    // Null sans la permission de lire le journal d'audit, ou quand l'adresse a ete effacee (12 mois).
    ip: string | null;
    at: string | null;
};
