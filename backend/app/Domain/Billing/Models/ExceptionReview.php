<?php

namespace App\Domain\Billing\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Reviewed" on an exception (DR-011). A flag only: it never changes business data.
 *
 * @property int $id
 * @property int $business_id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $reviewed_by
 * @property ?string $note
 * @property Carbon $created_at
 * @property-read User $reviewer
 */
class ExceptionReview extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    public const FINALISATION_EXCEPTION = 'finalisation_exception';

    public const PRICE_OVERRIDE = 'price_override';

    public const LATE_WORK = 'late_work';

    public const LATE_REQUEST = 'late_request';

    public const SUBJECTS = [self::FINALISATION_EXCEPTION, self::PRICE_OVERRIDE, self::LATE_WORK, self::LATE_REQUEST];

    protected $fillable = ['business_id', 'subject_type', 'subject_id', 'reviewed_by', 'note'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['subject_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
