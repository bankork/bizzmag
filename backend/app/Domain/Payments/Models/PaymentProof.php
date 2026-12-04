<?php

namespace App\Domain\Payments\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A photo or PDF that backs up one payment, such as a POS slip or a
 * transfer screenshot. Stored on the private disk and served only through
 * the API. It is never replaced or removed, like the payment it supports.
 *
 * @property int $id
 * @property int $business_id
 * @property int $payment_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property int $uploaded_by
 * @property Carbon $created_at
 * @property-read User $uploader
 */
class PaymentProof extends Model
{
    use AppendOnly;
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    public const DISK = 'local';

    protected $fillable = ['business_id', 'payment_id', 'path', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
