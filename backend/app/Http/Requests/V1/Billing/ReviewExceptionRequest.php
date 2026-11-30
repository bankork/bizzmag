<?php

namespace App\Http\Requests\V1\Billing;

use App\Domain\Billing\Models\ExceptionReview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mark one exception as reviewed (DR-011).
 */
class ReviewExceptionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'subject_type' => ['required', Rule::in(ExceptionReview::SUBJECTS)],
            'subject_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function note(): ?string
    {
        $note = trim((string) $this->validated('note'));

        return $note === '' ? null : $note;
    }
}
