<?php

namespace App\Domain\Documents\Models;

/**
 * The documents a customer can be given (SRS §4.14).
 */
enum DocumentType: string
{
    case Invoice = 'invoice';
    case Receipt = 'receipt';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Invoice',
            self::Receipt => 'Receipt',
        };
    }
}
