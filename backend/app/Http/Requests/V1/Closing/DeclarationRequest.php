<?php

namespace App\Http\Requests\V1\Closing;

use App\Domain\Closing\Support\Declaration;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The end-of-day declaration (FR-CASH-003), with the version the person
 * loaded. Amounts are kobo; empty means not entered yet.
 */
class DeclarationRequest extends FormRequest
{
    public const MAX_KOBO = 100_000_000_000;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'opening_float_kobo' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_KOBO],
            'declared_cash_kobo' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_KOBO],
            // A terminal's end-of-day net can be below zero when it refunded more than it took.
            'declared_pos_kobo' => ['nullable', 'integer', 'min:-'.self::MAX_KOBO, 'max:'.self::MAX_KOBO],
            'transfers_confirmed' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function declaration(): Declaration
    {
        $note = trim((string) $this->validated('note'));

        return new Declaration(
            $this->amount('opening_float_kobo'),
            $this->amount('declared_cash_kobo'),
            $this->amount('declared_pos_kobo'),
            (bool) $this->validated('transfers_confirmed', false),
            $note === '' ? null : $note,
        );
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    private function amount(string $field): ?int
    {
        $value = $this->validated($field);

        return $value === null ? null : (int) $value;
    }
}
