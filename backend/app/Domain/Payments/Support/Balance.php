<?php

namespace App\Domain\Payments\Support;

use App\Domain\Payments\Models\PaymentStatus;

/**
 * Total, net paid and balance of a visit as three separate figures
 * (FR-PAY-007, FR-PAY-012).
 */
final readonly class Balance
{
    public function __construct(
        public int $totalKobo,
        public int $netPaidKobo,
    ) {}

    /**
     * Never negative (I-6): the rules keep net paid at or below the total.
     */
    public function balanceKobo(): int
    {
        return max(0, $this->totalKobo - $this->netPaidKobo);
    }

    public function status(): PaymentStatus
    {
        return PaymentStatus::of($this->totalKobo, $this->netPaidKobo);
    }

    /**
     * @return array{total_kobo: int, paid_kobo: int, balance_kobo: int, payment_status: string}
     */
    public function toArray(): array
    {
        return [
            'total_kobo' => $this->totalKobo,
            'paid_kobo' => $this->netPaidKobo,
            'balance_kobo' => $this->balanceKobo(),
            'payment_status' => $this->status()->value,
        ];
    }
}
