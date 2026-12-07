<?php

namespace App\Http\Requests\Quiz;

use App\Enums\QuizQuestionType;
use App\Models\QuizQuestion;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Une question et ses propositions. Choix unique et vrai ou faux : exactement une bonne reponse ;
 * choix multiple : au moins une. Pour un vrai ou faux, le serveur pose lui-meme les deux options.
 */
class SaveQuizQuestionRequest extends QuizRequest
{
    protected function ability(): string
    {
        return 'manage';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $trueFalse = $this->input('type') === QuizQuestionType::TrueFalse->value;

        return [
            'type' => ['required', Rule::enum(QuizQuestionType::class)],
            'prompt' => ['required', 'string', 'max:1000'],
            'duration_seconds' => ['required', 'integer', 'between:'.QuizQuestion::MinDuration.','.QuizQuestion::MaxDuration],
            'options' => ['required', 'array', $trueFalse ? 'size:2' : 'between:2,4'],
            'options.*.text' => [$trueFalse ? 'nullable' : 'required', 'string', 'max:500'],
            'options.*.is_correct' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $type = QuizQuestionType::tryFrom((string) $this->input('type'));
            $options = $this->input('options');

            if ($type === null || ! is_array($options) || $validator->errors()->isNotEmpty()) {
                return;
            }

            $correct = count(array_filter($options, fn ($option) => filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)));

            if ($correct === 0) {
                $validator->errors()->add('options', __('quiz.editor.errors.no_correct'));
            } elseif ($correct > 1 && $type->hasSingleAnswer()) {
                $validator->errors()->add('options', __('quiz.editor.errors.single_with_many'));
            }
        }];
    }

    /**
     * Get the validated question in the shape `SaveQuizQuestion` expects.
     *
     * @return array{type: string, prompt: string, duration_seconds: int, options: array<int, array{text: string|null, is_correct: bool}>}
     */
    public function question(): array
    {
        $options = [];

        foreach ($this->collect('options') as $option) {
            $options[] = [
                'text' => is_array($option) && is_string($option['text'] ?? null) ? $option['text'] : null,
                'is_correct' => is_array($option) && filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return [
            'type' => $this->string('type')->toString(),
            'prompt' => $this->string('prompt')->toString(),
            'duration_seconds' => $this->integer('duration_seconds'),
            'options' => $options,
        ];
    }
}
