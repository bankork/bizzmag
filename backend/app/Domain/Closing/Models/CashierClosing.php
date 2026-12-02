<?php

namespace App\Domain\Closing\Models;

use App\Domain\Shared\Tenancy\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One person's end of day (FR-CASH-001, FR-CASH-009): what they declare,
 * the status and who submitted and approved it. The expected figures are
 * worked out live while it is a Draft and frozen as lines on submission.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $business_day
 * @property ClosingStatus $status
 * @property ?int $opening_float_kobo
 * @property ?int $declared_cash_kobo
 * @property ?int $declared_pos_kobo
 * @property bool $transfers_confirmed
 * @property ?string $note
 * @property int $submission_no
 * @property ?int $submitted_by
 * @property ?Carbon $submitted_at
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read ?User $approver
 * @property-read Collection<int, CashierClosingLine> $lines
 * @property-read Collection<int, ClosingEvent> $events
 */
class CashierClosing extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id', 'user_id', 'business_day', 'status', 'opening_float_kobo', 'declared_cash_kobo', 'declared_pos_kobo',
        'transfers_confirmed', 'note', 'submission_no', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'version',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'business_day' => 'string',
            'status' => ClosingStatus::class,
            'opening_float_kobo' => 'integer',
            'declared_cash_kobo' => 'integer',
            'declared_pos_kobo' => 'integer',
            'transfers_confirmed' => 'boolean',
            'submission_no' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Every submission's frozen lines, newest submission last.
     *
     * @return HasMany<CashierClosingLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CashierClosingLine::class)->orderBy('submission_no')->orderBy('id');
    }

    /**
     * @return HasMany<ClosingEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ClosingEvent::class)->orderBy('id');
    }
}
