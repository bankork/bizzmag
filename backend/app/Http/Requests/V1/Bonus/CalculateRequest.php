<?php

namespace App\Http\Requests\V1\Bonus;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The first day of the finished period to calculate (FR-BON-019): a Monday
 * for a weekly rule, the 1st for a monthly one.
 */
class CalculateRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['period_start' => ['required', 'date_format:Y-m-d']];
    }

    public function periodStart(): string
    {
        return (string) $this->validated('period_start');
    }
}
