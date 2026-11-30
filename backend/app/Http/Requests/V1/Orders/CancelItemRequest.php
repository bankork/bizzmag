<?php

namespace App\Http\Requests\V1\Orders;

use App\Http\Requests\V1\Concerns\RefundRules;
use App\Http\Requests\V1\ReasonRequest;

/**
 * Remove an item from an open visit, with a reason, and a refund when that
 * brings the total below what was paid (FR-PAY-015).
 */
class CancelItemRequest extends ReasonRequest
{
    use RefundRules;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + $this->refundRules();
    }
}
