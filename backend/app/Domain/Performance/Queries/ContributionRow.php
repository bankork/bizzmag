<?php

namespace App\Domain\Performance\Queries;

/**
 * One person's credit on one billed service line, with what the bonus
 * engine and the reports need about its bill. The collected figure uses
 * what has been paid on the bill now (FR-PERF-003).
 */
final readonly class ContributionRow
{
    public function __construct(
        public int $ledgerId,
        public int $employeeId,
        public int $executionId,
        public int $invoiceLineId,
        public int $invoiceId,
        public int $orderId,
        public string $billedDay,
        public string $serviceName,
        public int $catalogueItemId,
        public int $categoryId,
        public string $categoryName,
        public int $allocatedKobo,
        public int $participatedKobo,
        public int $contributors,
        public int $invoiceTotalKobo,
        public int $netPaidKobo,
        public int $collectedKobo,
    ) {}
}
