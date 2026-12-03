<?php

namespace App\Domain\Bonus\Engine;

/**
 * The engine's answer for one person and period.
 */
final readonly class BonusResult
{
    /**
     * @param  list<array{measure: string, required: int, actual: int}>  $unmetMinimums
     * @param  list<array<string, int>>  $steps  How the formula amount was reached.
     */
    public function __construct(
        public int $basis,
        public int $formulaKobo,
        public int $adjustmentsKobo,
        public int $payableKobo,
        public int $carryForwardKobo,
        public array $unmetMinimums,
        public array $steps,
    ) {}

    public function qualified(): bool
    {
        return $this->unmetMinimums === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'basis' => $this->basis,
            'formula_kobo' => $this->formulaKobo,
            'adjustments_kobo' => $this->adjustmentsKobo,
            'payable_kobo' => $this->payableKobo,
            'carry_forward_kobo' => $this->carryForwardKobo,
            'unmet_minimums' => $this->unmetMinimums,
            'steps' => $this->steps,
        ];
    }
}
