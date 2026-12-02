<?php

namespace App\Domain\Imports\Models;

/**
 * The two imports (FR-IMP-002): customers and the price list.
 */
enum ImportType: string
{
    case Customers = 'customers';
    case Catalogue = 'catalogue';

    public function label(): string
    {
        return match ($this) {
            self::Customers => 'Customers',
            self::Catalogue => 'Price list',
        };
    }
}
