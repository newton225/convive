<?php

namespace App\Http\Controllers\Events;

use App\Actions\Quiz\ImportQuizQuestions;
use App\Enums\AuditLogType;
use App\Exports\QuizTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\QuizImportRequest;
use App\Models\Event;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Support\Quiz\QuizAudit;
use App\Support\Quiz\QuizImportRow;
use App\Support\Quiz\QuizSpreadsheetParser;
use App\Support\Quiz\QuizTextParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Importer des questions par collage de texte ou par fichier Excel, avec un apercu qui n'enregistre
 * rien. Compte dans la limite des exports et imports (CLAUDE.md, « Limitation de debit »).
 */
class QuizImportController extends Controller
{
    /**
     * Read the source and send the rows back as a preview, without saving anything.
     */
    public function preview(QuizImportRequest $request, Tenant $tenant, Event $event, ImportQuizQuestions $import): RedirectResponse
    {
        Inertia::flash('quizImportPreview', array_map(
            fn (QuizImportRow $row) => $row->toArray(),
            $import->flagDuplicates(Quiz::forEvent($event), $this->rows($request)),
        ));

        return back();
    }

    /**
     * Read the source again and add its questions to the quiz.
     */
    public function confirm(QuizImportRequest $request, Tenant $tenant, Event $event, ImportQuizQuestions $import): RedirectResponse
    {
        $rows = $this->rows($request);
        $count = $import->handle(Quiz::forEvent($event), $rows);

        QuizAudit::record($event, $request->user(), AuditLogType::QuizQuestionsImported, [
            'count' => $count,
            'rounds' => array_values(array_unique(array_map(fn (QuizImportRow $row) => $row->round, $rows))),
            'source' => $request->file('file') === null ? 'text' : 'file',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('quiz.flash.imported', ['count' => $count])]);

        return back();
    }

    /**
     * Download the empty template.
     */
    public function template(Tenant $tenant, Event $event): BinaryFileResponse
    {
        Gate::authorize('manage', [Quiz::class, $tenant]);

        return Excel::download(new QuizTemplateExport, 'modele-questions.xlsx');
    }

    /**
     * @return array<int, QuizImportRow>
     */
    private function rows(QuizImportRequest $request): array
    {
        $file = $request->file('file');

        if ($file === null) {
            return (new QuizTextParser)->parse((string) $request->validated('text'));
        }

        try {
            return (new QuizSpreadsheetParser)->parse($file);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['file' => __('quiz.import.errors.file')]);
        }
    }
}
