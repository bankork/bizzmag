<?php

namespace App\Domain\Closing\Models;

use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Persistence\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The expected, declared and discrepancy figures for one method, frozen when
 * the closing was submitted (SRS §7.6.6). Never changed: a resubmission
 * after a return writes a new set with the next submission number.
 *
 * @property int $id
 * @property int $cashier_closing_id
 * @property int $submission_no
 * @property PaymentMethod $method
 * @property int $expected_kobo
 * @property int $declared_kobo
 * @property int $discrepancy_kobo
 * @property Carbon $created_at
 */
class CashierClosingLine extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $fillable = ['cashier_closing_id', 'submission_no', 'method', 'expected_kobo', 'declared_kobo', 'discrepancy_kobo'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'submission_no' => 'integer',
            'expected_kobo' => 'integer',
            'declared_kobo' => 'integer',
            'discrepancy_kobo' => 'integer',
        ];
    }
}
