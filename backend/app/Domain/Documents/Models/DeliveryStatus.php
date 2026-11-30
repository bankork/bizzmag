<?php

namespace App\Domain\Documents\Models;

/**
 * The outcome of sending a document by email (FR-RCT-009).
 */
enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
