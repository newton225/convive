<?php

namespace App\Http\Requests\Quiz;

use App\Models\Quiz;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Base des formulaires du jeu de questions : l'autorisation se joue avant la validation, pour
 * qu'un membre sans la permission n'apprenne rien de ce que le formulaire attend.
 */
abstract class QuizRequest extends FormRequest
{
    /**
     * Get the policy ability the request needs : `manage` or `host`.
     */
    abstract protected function ability(): string;

    public function authorize(): bool
    {
        $tenant = $this->route('tenant');

        return $tenant instanceof Tenant && Gate::allows($this->ability(), [Quiz::class, $tenant]);
    }
}
