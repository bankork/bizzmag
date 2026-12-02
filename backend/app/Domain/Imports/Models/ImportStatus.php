<?php

namespace App\Domain\Imports\Models;

/**
 * Checked (rows validated, nothing saved yet) → Imported, or → Discarded.
 * Failed means saving went wrong and nothing from the file was kept.
 */
enum ImportStatus: string
{
    case Checked = 'checked';
    case Imported = 'imported';
    case Failed = 'failed';
    case Discarded = 'discarded';
}
