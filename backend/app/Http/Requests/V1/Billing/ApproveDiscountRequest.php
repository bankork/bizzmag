<?php

namespace App\Http\Requests\V1\Billing;

use App\Http\Requests\V1\Concerns\RefundRules;
use App\Http\Requests\V1\Orders\OptionalReasonRequest;

/**
 * Approve an over-limit discount, with a refund when that brings the total
 * below what was paid (FR-PAY-015).
 */
class ApproveDiscountRequest extends OptionalReasonRequest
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
