<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\ExceptionReview;
use App\Domain\Billing\Queries\ExceptionsQuery;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\PaymentReversal;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Models\ReversalKind;
use App\Domain\Payments\Models\TransferStatus;
use App\Domain\Payments\Models\TransferVerification;
use App\Domain\Shared\Money\Money as Naira;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * "Review queue" (FR-DASH-011 to 013, FR-DASH-016): the P4 exceptions
 * (late work and requests, changed prices, bills with an exception) plus
 * over-limit discounts that were approved, removed items, reversals,
 * refunds, closing shortfalls and rejected transfers. Each can be marked
 * reviewed (DR-011); reviewed items leave the list but stay in reports.
 *
 * Each kind looks back at most LOOKBACK_DAYS, with LIMIT rows as a safety
 * cap, so the list stays quick however long the salon has run. The API
 * pages the combined list.
 */
final class Attention
{
    public const LIMIT = 2000;

    public const LOOKBACK_DAYS = 120;

    public function __construct(
        private readonly ExceptionsQuery $exceptions,
        private readonly Closings $closings,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?bool $reviewed = null): array
    {
        return ExceptionsQuery::reviewed($this->rows(), $reviewed);
    }

    public function unreviewedCount(): int
    {
        return count($this->list(false));
    }

    public function exists(string $subjectType, int $subjectId): bool
    {
        foreach ($this->rows() as $row) {
            if ($row['subject_type'] === $subjectType && $row['subject_id'] === $subjectId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return [
            ...$this->exceptions->rows(),
            ...$this->discountApprovals(),
            ...$this->itemCancellations(),
            ...$this->reversals(),
            ...$this->refunds(),
            ...$this->closingShortfalls(),
            ...$this->rejectedTransfers(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function discountApprovals(): array
    {
        $requests = ApprovalRequest::query()->with(['order.customer', 'requester'])
            ->where('subject_type', 'discount')->where('status', 'approved')
            ->where('decided_at', '>=', $this->since())->latest('decided_at')->limit(self::LIMIT)->get();
        $discounts = Discount::query()->with('item')->whereKey($requests->pluck('subject_id')->all())->get()->keyBy('id');
        $deciders = $this->names($requests->pluck('decided_by')->filter()->all());

        return $requests->map(function (ApprovalRequest $request) use ($discounts, $deciders): array {
            $discount = $discounts->get($request->subject_id);

            return $this->row('DSC', 'Discount above the limit approved', ExceptionReview::DISCOUNT_APPROVAL, $request->id, $request->order,
                $discount?->item->name_snapshot ?? 'Whole bill',
                trim($this->discountValue($discount).' Asked for by '.$request->requester->name.'.'), $deciders[$request->decided_by] ?? null, $request->decided_at ?? $request->created_at);
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function itemCancellations(): array
    {
        $items = OrderItem::query()->with('order.customer')->where('status', ItemStatus::Cancelled)
            ->where('cancelled_at', '>=', $this->since())->latest('cancelled_at')->limit(self::LIMIT)->get();
        $names = $this->names($items->pluck('cancelled_by')->filter()->all());

        return $items->map(fn (OrderItem $item) => $this->row('CAN', 'Item removed', ExceptionReview::ITEM_CANCELLATION, $item->id, $item->order,
            $item->name_snapshot, (string) $item->cancel_reason, $names[$item->cancelled_by] ?? null, $item->cancelled_at ?? Carbon::now(),
            ['amount_kobo' => $item->unit_price_kobo * $item->quantity]))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reversals(): array
    {
        return PaymentReversal::query()->with(['payment.order.customer', 'creator'])->where('kind', ReversalKind::Manual)
            ->where('created_at', '>=', $this->since())->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (PaymentReversal $reversal) => $this->row('REV', 'Payment reversed', ExceptionReview::REVERSAL, $reversal->id, $reversal->payment->order,
                null, Naira::fromKobo($reversal->payment->amount_kobo)->format().' by '.$reversal->payment->method->label().'. '.$reversal->reason,
                $reversal->creator->name, $reversal->created_at, ['amount_kobo' => $reversal->payment->amount_kobo]))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function refunds(): array
    {
        return Refund::query()->with(['order.customer', 'creator'])
            ->where('created_at', '>=', $this->since())->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Refund $refund) => $this->row('REF', 'Refund given', ExceptionReview::REFUND, $refund->id, $refund->order,
                null, Naira::fromKobo($refund->amount_kobo)->format().' by '.$refund->method->label().'. '.$refund->reason,
                $refund->creator->name, $refund->created_at, ['amount_kobo' => $refund->amount_kobo]))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function closingShortfalls(): array
    {
        $closings = CashierClosing::query()->with('user')->where('status', '!=', ClosingStatus::Draft)
            ->where('business_day', '>=', $this->since()->toDateString())->latest('business_day')->limit(self::LIMIT)->get();
        $discrepancies = $this->closings->discrepancies($closings->all());

        return $closings->filter(fn (CashierClosing $closing) => ($discrepancies[$closing->id] ?? 0) !== 0)
            ->map(fn (CashierClosing $closing) => $this->row('CLS', 'End of day does not match', ExceptionReview::CLOSING_DISCREPANCY, $closing->id, null,
                null, ($discrepancies[$closing->id] < 0 ? 'Short by ' : 'Over by ').Naira::fromKobo(abs($discrepancies[$closing->id]))->format()
                    .' on '.Carbon::parse($closing->business_day)->format('D j M').'. '.(string) $closing->note,
                $closing->user->name, $closing->submitted_at ?? $closing->updated_at,
                ['amount_kobo' => $discrepancies[$closing->id], 'closing_id' => $closing->id]))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rejectedTransfers(): array
    {
        return TransferVerification::query()->with(['payment.order.customer', 'decider'])->where('status', TransferStatus::Rejected)
            ->where('created_at', '>=', $this->since())->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (TransferVerification $verification) => $this->row('TRF', 'Transfer not received', ExceptionReview::REJECTED_TRANSFER, $verification->id,
                $verification->payment->order, null,
                Naira::fromKobo($verification->payment->amount_kobo)->format().' from '.($verification->payment->external_reference ?? 'no reference').'. '.(string) $verification->reason,
                $verification->decider->name, $verification->created_at, ['amount_kobo' => $verification->payment->amount_kobo]))->values()->all();
    }

    private function discountValue(?Discount $discount): string
    {
        if ($discount === null) {
            return '';
        }

        return $discount->value_bp !== null ? rtrim(rtrim(number_format($discount->value_bp / 100, 2), '0'), '.').'% off.' : Naira::fromKobo((int) $discount->value_kobo)->format().' off.';
    }

    private function since(): Carbon
    {
        return Carbon::now()->subDays(self::LOOKBACK_DAYS);
    }

    /**
     * @param  array<int, int|null>  $ids
     * @return array<int, string>
     */
    private function names(array $ids): array
    {
        return $ids === [] ? [] : User::query()->whereKey(array_unique($ids))->pluck('name', 'id')->all();
    }

    /**
     * Same shape as the P4 exception rows.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function row(string $code, string $label, string $subjectType, int $subjectId, ?ServiceOrder $order, ?string $itemName, string $detail, ?string $by, CarbonInterface $at, array $extra = []): array
    {
        return [
            'code' => $code,
            'label' => $label,
            'high_priority' => false,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'order' => $order === null ? null : ['id' => $order->id, 'reference' => $order->reference, 'customer_name' => $order->displayName()],
            'item_name' => $itemName,
            'detail' => trim($detail),
            'by' => $by,
            'at' => $at->toIso8601String(),
        ] + $extra;
    }
}
