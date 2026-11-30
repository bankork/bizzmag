<?php

namespace App\Http\Requests\V1\Billing;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Finalise a bill (FR-INV-005). The total the screen showed is required,
 * so a stale screen is refused. With an exception a reason is required
 * (FR-INV-014).
 */
class FinaliseRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'displayed_total_kobo' => ['required', 'integer', 'min:0'],
            'with_exception' => ['sometimes', 'boolean'],
            'reason' => ['required_if:with_exception,true', 'nullable', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.required_if' => 'Say why the bill is finalised with an exception.'];
    }

    public function displayedTotal(): int
    {
        return (int) $this->validated('displayed_total_kobo');
    }

    /**
     * The exception reason, or null for an ordinary finalisation.
     */
    public function exceptionReason(): ?string
    {
        return $this->boolean('with_exception') ? trim((string) $this->validated('reason')) : null;
    }
}
