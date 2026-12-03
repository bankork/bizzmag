<?php

namespace App\Domain\Bonus\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A rule's period (FR-BON-002, SRS §7.6.7): a week from Monday to Sunday,
 * or a calendar month, as business days.
 */
final readonly class BonusPeriod
{
    private function __construct(
        public string $start,
        public string $end,
        public string $kind,
    ) {}

    /**
     * @throws InvalidArgumentException when the start is not a Monday or the 1st
     */
    public static function starting(string $kind, string $start): self
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $start);

        if ($day === null || $day->toDateString() !== $start) {
            throw new InvalidArgumentException('Enter the first day of the period.');
        }

        if ($kind === 'weekly') {
            if (! $day->isMonday()) {
                throw new InvalidArgumentException('A weekly period starts on a Monday.');
            }

            return new self($start, $day->addDays(6)->toDateString(), $kind);
        }

        if ($day->day !== 1) {
            throw new InvalidArgumentException('A monthly period starts on the 1st of the month.');
        }

        return new self($start, $day->endOfMonth()->toDateString(), $kind);
    }

    /**
     * The latest finished period before the given day.
     */
    public static function lastFinished(string $kind, string $today): self
    {
        $day = CarbonImmutable::parse($today);

        return $kind === 'weekly'
            ? self::starting($kind, $day->startOfWeek(CarbonImmutable::MONDAY)->subWeek()->toDateString())
            : self::starting($kind, $day->startOfMonth()->subMonthNoOverflow()->toDateString());
    }

    public function hasEndedBefore(string $today): bool
    {
        return $this->end < $today;
    }

    /**
     * "November 2026" or "Week of 23 Nov 2026".
     */
    public function label(): string
    {
        $start = CarbonImmutable::parse($this->start);

        return $this->kind === 'weekly' ? 'Week of '.$start->format('j M Y') : $start->format('F Y');
    }

    /**
     * The period of a stored calculation, from its first and last day.
     */
    public static function fromRange(string $start, string $end): self
    {
        return self::starting(CarbonImmutable::parse($start)->addDays(6)->toDateString() === $end ? 'weekly' : 'monthly', $start);
    }

    public static function labelFor(string $start, string $end): string
    {
        return self::fromRange($start, $end)->label();
    }
}
