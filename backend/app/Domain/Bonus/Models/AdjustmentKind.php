<?php

namespace App\Domain\Bonus\Models;

/**
 * Why an adjustment exists (FR-BON-020): a correction to the work of a
 * settled period, or the negative remainder of a bonus that paid ₦0.
 */
enum AdjustmentKind: string
{
    case Correction = 'correction';
    case CarryForward = 'carry_forward';
}
