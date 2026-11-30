<?php

namespace App\Domain\Shared\Payments;

/**
 * A refund asked for together with a change that lowers a visit's total
 * below what was paid (FR-PAY-015, FR-INV-013). Both are saved together,
 * or neither.
 */
final readonly class RefundIntent
{
    /**
     * @param  string  $method  cash, pos or transfer (P5 Q3).
     */
    public function __construct(
        public int $amountKobo,
        public string $method,
    ) {}
}
