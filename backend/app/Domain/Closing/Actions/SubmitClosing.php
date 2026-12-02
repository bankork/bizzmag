<?php

namespace App\Domain\Closing\Actions;

use App\Domain\Closing\Events\ClosingSubmittedForReview;
use App\Domain\Closing\Exceptions\DeclarationIncomplete;
use App\Domain\Closing\Exceptions\DiscrepancyNoteRequired;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\CashierClosingLine;
use App\Domain\Closing\Models\ClosingEvent;
use App\Domain\Closing\Models\ClosingEventKind;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Closing\Support\ClosingLock;
use App\Domain\Closing\Support\Comparison;
use App\Domain\Closing\Support\Declaration;
use App\Domain\Closing\Support\ExpectedCollections;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Submits the person's own end of day (FR-CASH-003 to 007, FR-CASH-010,
 * §7.6.6): saves the declaration, works out the expected figures under the
 * closing lock, freezes expected, declared and discrepancy per method as
 * lines for this submission, and makes the closing read-only. From then on
 * the closing gate refuses the person's money for that day.
 *
 * Cash and POS must be declared (₦0 is fine); a transfer list with
 * anything on it must be confirmed; any discrepancy needs a note.
 */
final class SubmitClosing
{
    public function __construct(
        private readonly ClosingLock $closings,
        private readonly SaveDeclaration $declarations,
        private readonly ExpectedCollections $expected,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, int $closingId, int $version, Declaration $declaration): CashierClosing
    {
        return DB::transaction(function () use ($actor, $closingId, $version, $declaration): CashierClosing {
            $closing = $this->declarations->editable($this->closings->lock($closingId), $actor, $version);
            $closing = $this->declarations->apply($closing, $declaration);
            $expected = $this->expected->for($closing->business_id, $closing->user_id, $closing->business_day);

            if ($closing->declared_cash_kobo === null || $closing->declared_pos_kobo === null || ($expected->transfers !== [] && ! $closing->transfers_confirmed)) {
                throw new DeclarationIncomplete;
            }

            $lines = Comparison::of($expected, $closing);

            if (Comparison::hasDiscrepancy($lines) && trim((string) $closing->note) === '') {
                throw new DiscrepancyNoteRequired(context: ['lines' => $lines]);
            }

            $submission = $closing->submission_no + 1;

            foreach ($lines as $method => $line) {
                CashierClosingLine::query()->create(['cashier_closing_id' => $closing->id, 'submission_no' => $submission, 'method' => $method] + $line);
            }

            $closing->fill([
                'status' => ClosingStatus::Submitted,
                'submission_no' => $submission,
                'submitted_by' => $actor->id,
                'submitted_at' => CarbonImmutable::now(),
            ])->save();

            ClosingEvent::query()->create(['business_id' => $closing->business_id, 'cashier_closing_id' => $closing->id, 'kind' => ClosingEventKind::Submitted, 'created_by' => $actor->id]);

            $this->audit->record(new AuditEntry('closing.submitted', 'cashier_closing', $closing->id, after: [
                'business_day' => $closing->business_day,
                'person' => $closing->user()->value('name'),
                'submission_no' => $submission,
                'lines' => $lines,
                'discrepancy_kobo' => Comparison::totalDiscrepancy($lines),
                'opening_float_kobo' => $closing->opening_float_kobo,
            ], reason: $closing->note, actorId: $actor->id, businessId: $closing->business_id));

            ClosingSubmittedForReview::dispatch($closing->id, $actor->id);

            return $closing;
        }, 3);
    }
}
