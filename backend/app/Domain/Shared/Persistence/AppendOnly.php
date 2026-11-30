<?php

namespace App\Domain\Shared\Persistence;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * For records that are written once and never changed or deleted (SRS
 * §7.7.5): invoice revisions and lines, finalisation exceptions, R4
 * decisions. Any attempt through Eloquent fails loudly, so a mistake in
 * code can never rewrite history.
 *
 * Columns listed in $mutableColumns (for example a superseded flag) may
 * still be set once the record exists.
 *
 * @mixin Model
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (Model $model): void {
            $allowed = property_exists($model, 'mutableColumns') ? $model->mutableColumns : [];
            $changed = array_diff(array_keys($model->getDirty()), $allowed);

            if ($changed !== []) {
                throw new LogicException(class_basename($model).' records cannot be changed.');
            }
        });

        static::deleting(function (Model $model): void {
            throw new LogicException(class_basename($model).' records cannot be deleted.');
        });
    }
}
