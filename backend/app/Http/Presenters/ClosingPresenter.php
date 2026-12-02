<?php

namespace App\Http\Presenters;

use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\CashierClosingLine;
use App\Domain\Closing\Models\ClosingEvent;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Closing\Support\Comparison;
use App\Domain\Closing\Support\ExpectedCollections;
use App\Domain\Payments\Models\PaymentMethod;

/**
 * API view of a closing (FR-CASH-009): the declaration, expected against
 * declared per method (live while it is a Draft, frozen from the latest
 * submission once submitted), the transfers behind the transfer figure,
 * earlier submissions and the history.
 */
final class ClosingPresenter
{
    public function __construct(private readonly ExpectedCollections $expected) {}

    /**
     * @return array<string, mixed>
     */
    public function full(CashierClosing $closing): array
    {
        $closing->loadMissing(['user', 'approver', 'lines', 'events.creator']);
        $expected = $this->expected->for($closing->business_id, $closing->user_id, $closing->business_day);
        $lines = $this->lines($closing, Comparison::of($expected, $closing));

        return $this->summary($closing, $lines) + [
            'opening_float_kobo' => $closing->opening_float_kobo,
            'declared_cash_kobo' => $closing->declared_cash_kobo,
            'declared_pos_kobo' => $closing->declared_pos_kobo,
            'transfers_confirmed' => $closing->transfers_confirmed,
            'note' => $closing->note,
            'transfers' => $expected->transfers,
            'event_count' => $expected->eventCount,
            'submissions' => $closing->lines->groupBy('submission_no')
                ->map(fn ($set, $number) => ['submission_no' => (int) $number, 'lines' => $set->map(fn (CashierClosingLine $line) => $this->line($line))->values()->all()])
                ->values()->all(),
            'history' => $closing->events->map(fn (ClosingEvent $event) => [
                'kind' => $event->kind->value,
                'label' => $event->kind->label(),
                'by' => $event->creator->name,
                'at' => $event->created_at->toIso8601String(),
                'reason' => $event->reason,
                'sod_exempt' => $event->sod_exempt,
            ])->values()->all(),
        ];
    }

    /**
     * For lists: the figures without the transfer detail and history.
     *
     * @return array<string, mixed>
     */
    public function brief(CashierClosing $closing): array
    {
        $closing->loadMissing(['user', 'approver', 'lines']);
        $lines = $closing->status === ClosingStatus::Draft
            ? Comparison::of($this->expected->for($closing->business_id, $closing->user_id, $closing->business_day), $closing)
            : [];

        return $this->summary($closing, $this->lines($closing, $lines));
    }

    /**
     * @param  array<string, array{method: string, expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}>  $lines
     * @return array<string, mixed>
     */
    private function summary(CashierClosing $closing, array $lines): array
    {
        $frozen = $closing->status !== ClosingStatus::Draft;

        return [
            'id' => $closing->id,
            'business_day' => $closing->business_day,
            'status' => $closing->status->value,
            'status_label' => $closing->status->label(),
            'version' => $closing->version,
            'person' => ['id' => $closing->user_id, 'name' => $closing->user->name],
            'frozen' => $frozen,
            'lines' => array_values($lines),
            'expected_kobo' => array_sum(array_column($lines, 'expected_kobo')),
            'discrepancy_kobo' => $frozen || $closing->declared_cash_kobo !== null ? array_sum(array_column($lines, 'discrepancy_kobo')) : null,
            'submission_no' => $closing->submission_no,
            'submitted_at' => $closing->submitted_at?->toIso8601String(),
            'approved_by' => $closing->approver?->name,
            'approved_at' => $closing->approved_at?->toIso8601String(),
        ];
    }

    /**
     * Frozen lines of the latest submission once submitted; the live comparison while a Draft.
     *
     * @param  array<string, array{expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}>  $live
     * @return array<string, array{method: string, label: string, expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}>
     */
    private function lines(CashierClosing $closing, array $live): array
    {
        if ($closing->status !== ClosingStatus::Draft) {
            return $closing->lines->where('submission_no', $closing->submission_no)
                ->mapWithKeys(fn (CashierClosingLine $line) => [$line->method->value => $this->line($line)])->all();
        }

        $lines = [];

        foreach ($live as $method => $line) {
            $lines[$method] = ['method' => $method, 'label' => PaymentMethod::from($method)->label()] + $line;
        }

        return $lines;
    }

    /**
     * @return array{method: string, label: string, expected_kobo: int, declared_kobo: int, discrepancy_kobo: int}
     */
    private function line(CashierClosingLine $line): array
    {
        return [
            'method' => $line->method->value,
            'label' => $line->method->label(),
            'expected_kobo' => $line->expected_kobo,
            'declared_kobo' => $line->declared_kobo,
            'discrepancy_kobo' => $line->discrepancy_kobo,
        ];
    }
}
