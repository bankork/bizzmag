<?php

namespace App\Domain\Closing\Actions;

use App\Domain\Closing\Exceptions\ClosingNotEditable;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Closing\Support\ClosingLock;
use App\Domain\Closing\Support\Declaration;
use App\Domain\Shared\Exceptions\StaleVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves the person's own declaration on a Draft closing without submitting
 * it ("Save for later"). Only the person whose closing it is, only while it
 * is a Draft, and only against the version they loaded.
 */
final class SaveDeclaration
{
    public function __construct(private readonly ClosingLock $closings) {}

    public function __invoke(User $actor, int $closingId, int $version, Declaration $declaration): CashierClosing
    {
        return DB::transaction(function () use ($actor, $closingId, $version, $declaration): CashierClosing {
            $closing = $this->editable($this->closings->lock($closingId), $actor, $version);

            return $this->apply($closing, $declaration);
        }, 3);
    }

    /**
     * Checks the closing can be changed by this person. The caller holds the lock.
     */
    public function editable(CashierClosing $closing, User $actor, int $version): CashierClosing
    {
        if ($closing->user_id !== $actor->id || $closing->status !== ClosingStatus::Draft) {
            throw new ClosingNotEditable;
        }

        if ($closing->version !== $version) {
            throw new StaleVersion;
        }

        return $closing;
    }

    /**
     * Writes the declared figures and moves the version on. The caller holds the lock.
     */
    public function apply(CashierClosing $closing, Declaration $declaration): CashierClosing
    {
        $closing->fill([
            'opening_float_kobo' => $declaration->openingFloatKobo,
            'declared_cash_kobo' => $declaration->cashCountedKobo,
            'declared_pos_kobo' => $declaration->posKobo,
            'transfers_confirmed' => $declaration->transfersConfirmed,
            'note' => $declaration->note,
            'version' => $closing->version + 1,
        ])->save();

        return $closing;
    }
}
