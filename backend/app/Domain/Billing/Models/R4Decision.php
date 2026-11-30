<?php

namespace App\Domain\Billing\Models;

/**
 * What a supervisor decided about work recorded on a removed service (FR-REC-003).
 */
enum R4Decision: string
{
    case Reinstate = 'reinstate';
    case ConfirmCancellation = 'confirm_cancellation';
}
