<?php

namespace App\Domain\Bonus\Models;

use App\Domain\Shared\Persistence\AppendOnly;
use Illuminate\Database\Eloquent\Model;

/**
 * One ledger row a calculation used, with the share of its bill that was
 * paid at that moment (FR-BON-008, FR-BON-021). Never changed.
 *
 * @property int $id
 * @property int $bonus_calculation_id
 * @property int $ledger_id
 * @property int $invoice_id
 * @property int $allocated_kobo
 * @property int $collected_kobo
 * @property int $ratio_numerator
 * @property int $ratio_denominator
 */
class BonusCalculationInput extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $fillable = ['bonus_calculation_id', 'ledger_id', 'invoice_id', 'allocated_kobo', 'collected_kobo', 'ratio_numerator', 'ratio_denominator'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'allocated_kobo' => 'integer',
            'collected_kobo' => 'integer',
            'ratio_numerator' => 'integer',
            'ratio_denominator' => 'integer',
        ];
    }
}
