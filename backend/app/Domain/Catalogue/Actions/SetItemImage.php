<?php

namespace App\Domain\Catalogue\Actions;

use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Files\Pictures;
use App\Domain\Shared\Locking\RowLock;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, replaces or removes the menu image of a service or product
 * (optional). It shows on the New visit cards and in the catalogue list;
 * without one the category's icon is used. Variants use their service's.
 */
final class SetItemImage
{
    public function __construct(
        private readonly RowLock $locks,
        private readonly AuditRecorder $audit,
        private readonly Pictures $pictures,
    ) {}

    public function __invoke(User $actor, CatalogueItem $item, ?UploadedFile $file): CatalogueItem
    {
        if ($item->isVariant()) {
            throw ValidationException::withMessages(['image' => 'Add the image to the service. Its variants use it.']);
        }

        $save = function (?string $path) use ($item): CatalogueItem {
            $this->locks->forUpdate('catalogue_items', $item->id);
            $old = $item->newQuery()->whereKey($item->id)->value('image_path');
            $item->forceFill(['image_path' => $path])->save();
            $this->pictures->forget(CatalogueItem::IMAGE_DISK, is_string($old) ? $old : null);

            $change = $path === null ? 'removed' : ($old === null ? 'added' : 'replaced');
            $this->audit->record(new AuditEntry('catalogue.image_changed', 'catalogue_item', $item->id, after: ['name' => $item->name, 'image' => $change]));

            return $item;
        };

        if ($file === null) {
            return DB::transaction(fn () => $save(null));
        }

        return $this->pictures->store(CatalogueItem::IMAGE_DISK, 'catalogue-images', $item->business_id, $file, $save);
    }
}
