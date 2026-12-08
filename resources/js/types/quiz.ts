export type QuizQuestionTypeValue = 'single' | 'multiple' | 'true_false';

export type QuizPhaseValue =
    | 'idle'
    | 'open'
    | 'closed'
    | 'revealed'
    | 'drawn'
    | 'ended';

// L'editeur (`Support\Quiz\QuizEditorPresenter`) : bonnes reponses comprises, back-office seulement.
export type QuizEditorOption = {
    id: number;
    label: string;
    text: string;
    isCorrect: boolean;
};

export type QuizEditorQuestion = {
    id: number;
    position: number;
    type: QuizQuestionTypeValue;
    prompt: string;
    durationSeconds: number;
    isPlayed: boolean;
    options: QuizEditorOption[];
};

export type QuizEditorRound = {
    id: number;
    name: string;
    position: number;
    questions: QuizEditorQuestion[];
};

export type QuizEditor = {
    id: number;
    requiresArrival: boolean;
    shuffleQuestions: boolean;
    // Une question jouee : l'ordre ne change plus.
    started: boolean;
    phase: QuizPhaseValue;
    rounds: QuizEditorRound[];
};

// Une ligne de l'apercu d'import (`Support\Quiz\QuizImportRow::toArray`).
export type QuizImportRow = {
    line: number;
    round: string;
    prompt: string;
    type: QuizQuestionTypeValue | null;
    options: { label: string; text: string; isCorrect: boolean }[];
    durationSeconds: number;
    errors: string[];
};

// L'etat en direct (`Support\Quiz\QuizStatePresenter`). Les bonnes reponses n'y figurent qu'a
// partir de la revelation.
export type QuizLiveOption = {
    id: number;
    label: string;
    text: string;
};

export type QuizLiveQuestion = {
    id: number;
    prompt: string;
    type: QuizQuestionTypeValue;
    options: QuizLiveOption[];
    closesAt: string | null;
    durationSeconds: number;
    roundName: string;
    roundPosition: number;
    position: number;
    total: number;
};

export type QuizWinner = {
    name: string;
    tableNumber: number | null;
} | null;

export type QuizState = {
    phase: QuizPhaseValue;
    serverNow: string;
    question: QuizLiveQuestion | null;
    correctOptionIds: number[] | null;
    correctCount: number | null;
    answerCount: number;
    winner: QuizWinner;
    drawn: boolean;
    // Bonnes reponses retenues a la designation : 1, le gagnant l'est sans tirage.
    eligibleCount: number | null;
    // Telephones qui jouent en ce moment.
    playerCount: number;
    remaining: number;
};

// Ce que le telephone de l'invite recoit en plus de l'etat commun.
export type QuizPlayerView = {
    name: string;
    answeredOptionIds: number[] | null;
};

export type QuizResult = {
    questionId: number;
    answered: boolean;
    correct: boolean | null;
    won: boolean;
};

// Le canal public du jeu sur Reverb (`quiz.{organisation}.{jeu}`) et son identifiant d'organisation.
export type QuizChannel = {
    name: string;
};

// La liste des gagnants (`Events\QuizWinnerController`), onglet par onglet.
export type QuizDrawRow = {
    id: number;
    questionPosition: number;
    prompt: string;
    winner: {
        playerId: number;
        name: string;
        reference: string | null;
        tableNumber: number | null;
    } | null;
    eligibleCount: number;
    drawnAt: string;
    handedOutAt: string | null;
};

export type QuizPlayerRow = {
    id: number;
    name: string;
    reference: string | null;
    joinedAt: string;
    bound: boolean;
    releasedAt: string | null;
};

export type QuizWinnersTab = 'winners' | 'players';

// Le billet venu du bouton « Jouer » de sa page, propose en un toucher.
export type QuizLinkedTicket = {
    id: number;
    signature: string;
    name: string;
};

export type QuizRefusalReason =
    | 'not_arrived'
    | 'already_bound'
    | 'not_confirmed'
    | 'ended'
    | 'full'
    | 'invalid_ticket';

// Un jeu pret dans le mode jeu : le minimum a projeter, jamais de montant ni d'invite.
export type QuizModeGame = {
    eventId: number;
    name: string;
    startsAt: string | null;
    questionCount: number;
    started: boolean;
};

// Un evenement vers lequel copier les questions du jeu : nom et date seulement.
export type QuizCopyTarget = {
    id: number;
    name: string;
    startsAt: string | null;
};

// La partie d'essai vue de l'editeur (`QuizController::rehearsal`) : ou elle en est, jamais ses questions.
export type QuizRehearsalSummary = {
    phase: QuizState['phase'];
    playerCount: number;
    questionCount: number;
    source: QuizRehearsalSource;
    cardCount: number;
    canHost: boolean;
};

// La partie d'essai vue du telephone : son code remplace le billet dans les adresses.
export type QuizRehearsalLink = {
    code: string;
    // Avec des cartes fictives, on rejoint en scannant sa carte, comme un billet imprime.
    usesCards: boolean;
};

export type QuizRehearsalSource = 'real' | 'demo';

// Une carte fictive de l'essai.
export type QuizRehearsalTicket = {
    id: number;
    name: string;
    qr: string;
    entered: boolean;
    // Le billet fictif en ligne, a envoyer par WhatsApp.
    ticketUrl: string | null;
};

// « Mes resultats » d'un joueur, une fois le jeu termine (`QuizPlayerHistory`).
export type QuizHistory = {
    wins: number[];
    questions: {
        question: QuizLiveQuestion;
        chosenOptionIds: number[] | null;
        correctOptionIds: number[];
        answered: boolean;
        correct: boolean | null;
        won: boolean;
    }[];
};
