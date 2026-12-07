<?php

namespace App\Support\Quiz;

use App\Enums\QuizQuestionType;
use App\Models\QuizQuestion;

/**
 * Une question lue d'un texte colle ou d'un fichier Excel, avant tout enregistrement. Ses erreurs
 * sont des cles de `lang/{fr,en}/quiz.php` : l'apercu les affiche ligne par ligne.
 */
final class QuizImportRow
{
    /**
     * @param  array<int, array{label: string, text: string, isCorrect: bool}>  $options
     * @param  array<int, string>  $errors
     */
    public function __construct(
        public string $round,
        public string $prompt,
        public ?QuizQuestionType $type,
        public array $options,
        public int $durationSeconds,
        public int $line,
        public array $errors = [],
    ) {}

    /**
     * Check the rules every imported question must meet, whatever its source.
     */
    public function check(): self
    {
        if (trim($this->prompt) === '') {
            $this->errors[] = 'quiz.import.errors.missing_prompt';
        }

        if ($this->type === null) {
            $this->errors[] = 'quiz.import.errors.unknown_type';
        }

        if (count($this->options) < 2) {
            $this->errors[] = 'quiz.import.errors.too_few_options';
        }

        $correct = count(array_filter($this->options, fn (array $option) => $option['isCorrect']));

        if ($correct === 0) {
            $this->errors[] = 'quiz.import.errors.no_correct';
        } elseif ($correct > 1 && $this->type?->hasSingleAnswer()) {
            $this->errors[] = 'quiz.import.errors.single_with_many';
        }

        if ($this->durationSeconds < QuizQuestion::MinDuration || $this->durationSeconds > QuizQuestion::MaxDuration) {
            $this->errors[] = 'quiz.import.errors.duration_out_of_range';
        }

        $this->errors = array_values(array_unique($this->errors));

        return $this;
    }

    /**
     * Determine whether the row can be saved.
     */
    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * Get the row as sent to the preview.
     *
     * @return array{line: int, round: string, prompt: string, type: string|null, options: array<int, array{label: string, text: string, isCorrect: bool}>, durationSeconds: int, errors: array<int, string>}
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line,
            'round' => $this->round,
            'prompt' => $this->prompt,
            'type' => $this->type?->value,
            'options' => $this->options,
            'durationSeconds' => $this->durationSeconds,
            'errors' => $this->errors,
        ];
    }
}
