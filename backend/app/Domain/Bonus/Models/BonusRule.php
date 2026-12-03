<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A named bonus rule (FR-BON-001). Its definition lives in versions; the
 * rule points at the current one. Switched off, never deleted.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property bool $is_active
 * @property ?int $current_version_id
 * @property int $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ?BonusRuleVersion $currentVersion
 * @property-read Collection<int, BonusRuleVersion> $versions
 */
class BonusRule extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['business_id', 'name', 'is_active', 'current_version_id', 'created_by'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<BonusRuleVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(BonusRuleVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<BonusRuleVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(BonusRuleVersion::class)->orderByDesc('version_no');
    }
}
