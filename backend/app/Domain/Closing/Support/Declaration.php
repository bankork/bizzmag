<?php

namespace App\Domain\Closing\Support;

/**
 * What the person declares at the end of the day (FR-CASH-003): the cash
 * counted with an optional opening float, the POS total from the
 * terminal's end-of-day slip, confirmation of the transfer list, and a note.
 */
final readonly class Declaration
{
    public function __construct(
        public ?int $openingFloatKobo,
        public ?int $cashCountedKobo,
        public ?int $posKobo,
        public bool $transfersConfirmed,
        public ?string $note,
    ) {}
}
