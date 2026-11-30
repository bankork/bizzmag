<?php

namespace App\Domain\Documents\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One attempt to email a document, with its outcome (FR-RCT-009).
 *
 * @property int $id
 * @property int $business_id
 * @property DocumentType $document_type
 * @property int $document_id
 * @property int $service_order_id
 * @property string $channel
 * @property string $recipient
 * @property DeliveryStatus $status
 * @property ?string $error
 * @property ?Carbon $sent_at
 * @property int $created_by
 * @property ?Carbon $created_at
 * @property-read User $creator
 */
class DocumentDelivery extends Model
{
    use BelongsToBusiness;

    public const EMAIL = 'email';

    protected $fillable = ['business_id', 'document_type', 'document_id', 'service_order_id', 'channel', 'recipient', 'status', 'created_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'document_id' => 'integer',
            'service_order_id' => 'integer',
            'status' => DeliveryStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
