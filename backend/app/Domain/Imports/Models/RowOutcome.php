<?php

namespace App\Domain\Imports\Models;

enum RowOutcome: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Duplicate = 'duplicate';
    case Created = 'created';
    case Skipped = 'skipped';
}
