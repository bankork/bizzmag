<?php

namespace App\Domain\Bonus\Engine;

/**
 * One person's figures for a period, within what a rule counts.
 */
final readonly class BasisFigures
{
    public function __construct(
        public int $allocatedKobo,
        public int $collectedKobo,
        public int $services,
    ) {}
}
