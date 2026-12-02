<?php

namespace App\Domain\Closing\Support;

use App\Domain\Payments\Models\PaymentMethod;

/**
 * What one person should have taken in on one business day, per method
 * (SRS §7.6.6), and the transfers behind the transfer figure.
 */
final readonly class ExpectedFigures
{
    /**
     * @param  array<string, int>  $byMethod  Method value => expected kobo (cash, pos, transfer).
     * @param  list<array{payment_id: int, order_id: int, reference: string, customer_name: string, amount_kobo: int, external_reference: ?string, status: string, reversed: bool}>  $transfers
     * @param  int  $eventCount  Payments, reversals and refunds counted.
     */
    public function __construct(
        public array $byMethod,
        public array $transfers,
        public int $eventCount,
    ) {}

    public function for(PaymentMethod $method): int
    {
        return $this->byMethod[$method->value] ?? 0;
    }

    public function total(): int
    {
        return array_sum($this->byMethod);
    }
}
