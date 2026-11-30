<?php

namespace App\Domain\Documents\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A link that opens one document without signing in (SEC-022). Only a
 * SHA-256 hash of the 128-bit token is stored, so the database alone
 * cannot open anything. It expires, can be revoked, and serves exactly one
 * document.
 *
 * @property int $id
 * @property int $business_id
 * @property string $token_hash
 * @property DocumentType $document_type
 * @property int $document_id
 * @property Carbon $expires_at
 * @property ?Carbon $revoked_at
 * @property int $created_by
 * @property int $opened_count
 * @property ?Carbon $last_opened_at
 * @property ?Carbon $created_at
 * @property-read User $creator
 */
class SharedDocumentLink extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['business_id', 'token_hash', 'document_type', 'document_id', 'expires_at', 'created_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'document_id' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'opened_count' => 'integer',
            'last_opened_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
