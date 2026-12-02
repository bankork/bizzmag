<?php

namespace App\Domain\Reporting\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A reporting period as business days in the salon's timezone (FR-DASH-002,
 * FR-DASH-009): today, this week (Monday to today), this month, this year,
 * or a custom range of at most 366 days. Money is dated by the business day
 * stored on each record (BR-050), so no timezone maths happens in SQL; the
 * UTC bounds are only for records that keep an instant (visits, work).
 */
final readonly class Period
{
    public const PRESETS = ['today', 'week', 'month', 'year'];

    public const MAX_DAYS = 366;

    private function __construct(
        public string $from,
        public string $to,
        public string $preset,
        public string $timezone,
    ) {}

    public static function preset(string $preset, string $today, string $timezone): self
    {
        $day = CarbonImmutable::parse($today, $timezone);

        return match ($preset) {
            'today' => new self($today, $today, $preset, $timezone),
            'week' => new self($day->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $today, $preset, $timezone),
            'month' => new self($day->startOfMonth()->toDateString(), $today, $preset, $timezone),
            'year' => new self($day->startOfYear()->toDateString(), $today, $preset, $timezone),
            default => throw new InvalidArgumentException("Unknown period {$preset}."),
        };
    }

    public static function custom(string $from, string $to, string $timezone): self
    {
        $start = CarbonImmutable::parse($from, $timezone);
        $end = CarbonImmutable::parse($to, $timezone);

        if ($end->lt($start) || $start->diffInDays($end) >= self::MAX_DAYS) {
            throw new InvalidArgumentException('Choose an end date on or after the start, at most a year apart.');
        }

        return new self($start->toDateString(), $end->toDateString(), 'custom', $timezone);
    }

    /**
     * The first instant of the period, in UTC.
     */
    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->from, $this->timezone)->startOfDay()->utc();
    }

    /**
     * The first instant after the period, in UTC.
     */
    public function endsBefore(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->to, $this->timezone)->addDay()->startOfDay()->utc();
    }

    /**
     * @return array{from: string, to: string, preset: string}
     */
    public function toArray(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'preset' => $this->preset];
    }
}
