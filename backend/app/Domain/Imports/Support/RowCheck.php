<?php

namespace App\Domain\Imports\Support;

/**
 * The result of checking one row: cleaned values, errors per field, and
 * what it duplicates (an existing record, or an earlier row of the file).
 */
final readonly class RowCheck
{
    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public array $values,
        public array $errors = [],
        public ?string $duplicateOf = null,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
