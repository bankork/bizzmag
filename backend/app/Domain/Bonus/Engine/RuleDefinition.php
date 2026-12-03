<?php

namespace App\Domain\Bonus\Engine;

use InvalidArgumentException;

/**
 * One version of a bonus rule (FR-BON-002 to 007, DR-009), stored as JSON
 * with a schema version:
 *
 * - period: weekly (Monday to Sunday) or monthly (calendar month);
 * - basis: allocated contribution, collected contribution, or service count;
 * - formula: percentage (rate_bp) of a money basis, or per_service
 *   (amount_kobo) on the count basis; threshold (threshold, amount_kobo);
 *   tiered (tiers of from and rate_bp, money bases only), each tier
 *   applying to the part of the basis inside it;
 * - filters: service categories, people (employee profile IDs), roles;
 *   empty means everyone or everything;
 * - minimums: service count and allocated contribution, all of which must be met.
 *
 * Money is kobo. A threshold on the count basis is a number of services.
 */
final readonly class RuleDefinition
{
    public const SCHEMA_VERSION = 1;

    public const PERIODS = ['weekly', 'monthly'];

    public const BASES = ['allocated', 'collected', 'count'];

    public const FORMULAS = ['percentage', 'per_service', 'threshold', 'tiered'];

    public const MAX_TIERS = 10;

    /**
     * @param  array<string, mixed>  $formula
     * @param  list<int>  $categoryIds
     * @param  list<int>  $employeeIds
     * @param  list<int>  $roleIds
     */
    private function __construct(
        public string $period,
        public string $basis,
        public string $formulaType,
        public array $formula,
        public array $categoryIds,
        public array $employeeIds,
        public array $roleIds,
        public ?int $minimumServices,
        public ?int $minimumAllocatedKobo,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException naming the field that is wrong
     */
    public static function fromArray(array $data): self
    {
        $period = self::oneOf($data['period'] ?? null, self::PERIODS, 'period');
        $basis = self::oneOf($data['basis'] ?? null, self::BASES, 'basis');
        $formula = is_array($data['formula'] ?? null) ? $data['formula'] : throw new InvalidArgumentException('formula: Choose how the bonus is worked out.');
        $type = self::oneOf($formula['type'] ?? null, self::FORMULAS, 'formula.type');
        $money = $basis !== 'count';

        $clean = match ($type) {
            'percentage' => $money
                ? ['type' => $type, 'rate_bp' => self::integer($formula['rate_bp'] ?? null, 'formula.rate_bp', 1, 10000)]
                : throw new InvalidArgumentException('formula.type: For a number of services, pay a fixed amount per service instead of a percentage.'),
            'per_service' => ! $money
                ? ['type' => $type, 'amount_kobo' => self::integer($formula['amount_kobo'] ?? null, 'formula.amount_kobo', 1)]
                : throw new InvalidArgumentException('formula.type: A fixed amount per service needs the number-of-services basis.'),
            'threshold' => [
                'type' => $type,
                'threshold' => self::integer($formula['threshold'] ?? null, 'formula.threshold', 1),
                'amount_kobo' => self::integer($formula['amount_kobo'] ?? null, 'formula.amount_kobo', 1),
            ],
            'tiered' => $money
                ? ['type' => $type, 'tiers' => self::tiers($formula['tiers'] ?? null)]
                : throw new InvalidArgumentException('formula.type: Tiers work on money, not on a number of services.'),
            default => throw new InvalidArgumentException('formula.type: Choose how the bonus is worked out.'),
        };

        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        $minimums = is_array($data['minimums'] ?? null) ? $data['minimums'] : [];

        return new self(
            $period,
            $basis,
            $type,
            $clean,
            self::ids($filters['category_ids'] ?? [], 'filters.category_ids'),
            self::ids($filters['employee_ids'] ?? [], 'filters.employee_ids'),
            self::ids($filters['role_ids'] ?? [], 'filters.role_ids'),
            isset($minimums['service_count']) ? self::integer($minimums['service_count'], 'minimums.service_count', 1) : null,
            isset($minimums['allocated_kobo']) ? self::integer($minimums['allocated_kobo'], 'minimums.allocated_kobo', 1) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'period' => $this->period,
            'basis' => $this->basis,
            'formula' => $this->formula,
            'filters' => ['category_ids' => $this->categoryIds, 'employee_ids' => $this->employeeIds, 'role_ids' => $this->roleIds],
            'minimums' => ['service_count' => $this->minimumServices, 'allocated_kobo' => $this->minimumAllocatedKobo],
        ];
    }

    public function usesMoneyBasis(): bool
    {
        return $this->basis !== 'count';
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function oneOf(mixed $value, array $allowed, string $field): string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("{$field}: Choose one of ".implode(', ', $allowed).'.');
        }

        return $value;
    }

    private static function integer(mixed $value, string $field, int $min, ?int $max = null): int
    {
        if (! is_int($value) || $value < $min || ($max !== null && $value > $max)) {
            $range = $max === null ? "at least {$min}" : "between {$min} and {$max}";

            throw new InvalidArgumentException("{$field}: Enter a whole number {$range}.");
        }

        return $value;
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $value, string $field): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException("{$field}: Expected a list.");
        }

        $ids = [];

        foreach ($value as $id) {
            $ids[] = self::integer($id, $field, 1);
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Tiers start at ₦0, rise strictly, and each has a rate from 0% to 100%.
     *
     * @return list<array{from: int, rate_bp: int}>
     */
    private static function tiers(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) > self::MAX_TIERS) {
            throw new InvalidArgumentException('formula.tiers: Add between 1 and '.self::MAX_TIERS.' tiers.');
        }

        $tiers = [];
        $previous = -1;

        foreach ($value as $index => $tier) {
            $from = self::integer(is_array($tier) ? ($tier['from'] ?? null) : null, "formula.tiers.{$index}.from", 0);
            $rate = self::integer(is_array($tier) ? ($tier['rate_bp'] ?? null) : null, "formula.tiers.{$index}.rate_bp", 0, 10000);

            if ($index === 0 && $from !== 0) {
                throw new InvalidArgumentException('formula.tiers.0.from: The first tier starts at ₦0.');
            }

            if ($from <= $previous) {
                throw new InvalidArgumentException("formula.tiers.{$index}.from: Each tier starts above the one before it.");
            }

            $tiers[] = ['from' => $from, 'rate_bp' => $rate];
            $previous = $from;
        }

        return $tiers;
    }
}
