<?php

namespace App\Domain\Billing\Queries;

/**
 * One problem found on a visit.
 */
final readonly class Finding
{
    public function __construct(
        public Discrepancy $code,
        public ?int $orderItemId = null,
        public ?int $executionId = null,
        public ?string $itemName = null,
    ) {}

    /**
     * @return array{code: string, blocking: bool, high_priority: bool, label: string, order_item_id: ?int, execution_id: ?int, item_name: ?string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code->value,
            'blocking' => $this->code->isBlocking(),
            'high_priority' => $this->code->isHighPriority(),
            'label' => $this->code->label(),
            'order_item_id' => $this->orderItemId,
            'execution_id' => $this->executionId,
            'item_name' => $this->itemName,
        ];
    }

    /**
     * What a finalisation exception keeps (FR-INV-014).
     *
     * @return array{code: string, order_item_id: ?int, execution_id: ?int, item_name: ?string}
     */
    public function snapshot(): array
    {
        return [
            'code' => $this->code->value,
            'order_item_id' => $this->orderItemId,
            'execution_id' => $this->executionId,
            'item_name' => $this->itemName,
        ];
    }
}
