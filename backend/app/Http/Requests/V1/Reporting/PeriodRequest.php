<?php

namespace App\Http\Requests\V1\Reporting;

use App\Domain\Business\Models\Business;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Reporting\Support\Period;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * A reporting period (FR-DASH-009): period=today|week|month|year, or
 * from and to (YYYY-MM-DD) for a custom range of at most a year. Defaults
 * to today.
 */
class PeriodRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in([...Period::PRESETS, 'custom'])],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d'],
            'format' => ['nullable', Rule::in(['json', 'csv'])],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('from') === null) {
                return;
            }

            try {
                Period::custom((string) $this->input('from'), (string) $this->input('to'), 'UTC');
            } catch (InvalidArgumentException $error) {
                $validator->errors()->add('to', $error->getMessage());
            }
        }];
    }

    public function period(): Period
    {
        $timezone = $this->timezone();

        if ($this->validated('from') !== null) {
            return Period::custom((string) $this->validated('from'), (string) $this->validated('to'), $timezone);
        }

        return Period::preset((string) ($this->validated('period') ?? 'today'), $this->today(), $timezone);
    }

    public function today(): string
    {
        return app(BusinessClock::class)->today($this->businessId());
    }

    public function businessId(): int
    {
        return app(CurrentBusiness::class)->require();
    }

    public function wantsCsv(): bool
    {
        return $this->validated('format') === 'csv';
    }

    private function timezone(): string
    {
        return Business::query()->findOrFail($this->businessId())->timezone;
    }
}
