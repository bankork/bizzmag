<?php

namespace App\Domain\Billing\Queries;

use App\Domain\Billing\Models\ExceptionReview;
use App\Domain\Billing\Models\FinalisationException;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Execution\Models\Execution;
use App\Domain\Orders\Models\ItemOrigin;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The exceptions list (DR-011): late work or extra requests on services
 * not on the bill (R7, high priority), changed prices (R8) and bills
 * finalised with an exception (R9), newest first, each with whether it has
 * been reviewed. The P6 dashboard shows the same list.
 */
final class ExceptionsQuery
{
    /** A safety cap on each kind of row; the API pages the combined list. */
    public const LIMIT = 2000;

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?bool $reviewed = null): array
    {
        return self::reviewed($this->rows(), $reviewed);
    }

    /**
     * The rows before reviews are attached, for lists that add kinds of their own.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        return [...$this->lateWork(), ...$this->lateRequests(), ...$this->priceChanges(), ...$this->finalisedWithException()];
    }

    /**
     * Attaches each row's review, keeps reviewed or not reviewed ones when asked,
     * and orders high priority first, then newest.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function reviewed(array $rows, ?bool $reviewed): array
    {
        $reviews = ExceptionReview::query()->with('reviewer')->get()->keyBy(fn (ExceptionReview $review) => $review->subject_type.':'.$review->subject_id);

        $rows = array_map(function (array $row) use ($reviews): array {
            $review = $reviews->get($row['subject_type'].':'.$row['subject_id']);
            $row['review'] = $review === null ? null : [
                'by' => $review->reviewer->name,
                'at' => $review->created_at->toIso8601String(),
                'note' => $review->note,
            ];

            return $row;
        }, $rows);

        if ($reviewed !== null) {
            $rows = array_values(array_filter($rows, fn (array $row) => ($row['review'] !== null) === $reviewed));
        }

        usort($rows, fn (array $a, array $b) => [$b['high_priority'], $b['at']] <=> [$a['high_priority'], $a['at']]);

        return $rows;
    }

    public function exists(string $subjectType, int $subjectId): bool
    {
        foreach ($this->list() as $row) {
            if ($row['subject_type'] === $subjectType && $row['subject_id'] === $subjectId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lateWork(): array
    {
        $executions = Execution::query()->with(['item.order.customer', 'submitter'])->where('late', true)->active()->latest('submitted_at')->limit(self::LIMIT)->get();
        $rows = [];

        foreach ($executions as $execution) {
            $item = $execution->item;

            if ($this->isBilled($item)) {
                continue;
            }

            $rows[] = $this->row(Discrepancy::R7, ExceptionReview::LATE_WORK, $execution->id, $item->order, $item->name_snapshot,
                'Recorded after the bill on a service that is not on it.', $execution->submitter->name, $execution->submitted_at);
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lateRequests(): array
    {
        $items = OrderItem::query()->with(['order.customer'])
            ->where('origin', ItemOrigin::AdditionalRequest)
            ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Finalised)->whereColumn('order_items.created_at', '>=', 'service_orders.finalised_at'))
            ->latest()->limit(self::LIMIT)->get();
        $names = User::query()->whereKey($items->pluck('requested_by')->unique()->all())->pluck('name', 'id');

        return $items->map(fn (OrderItem $item) => $this->row(Discrepancy::R7, ExceptionReview::LATE_REQUEST, $item->id, $item->order, $item->name_snapshot,
            'Extra service asked for after the bill.', $names[$item->requested_by] ?? null, $item->created_at ?? Carbon::now()))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function priceChanges(): array
    {
        $items = OrderItem::query()->with(['order.customer'])->whereNotNull('override_price_kobo')
            ->where('status', '!=', ItemStatus::Cancelled)->latest('override_at')->limit(self::LIMIT)->get();
        $names = User::query()->whereKey($items->pluck('override_by')->filter()->unique()->all())->pluck('name', 'id');

        return $items->map(fn (OrderItem $item) => $this->row(Discrepancy::R8, ExceptionReview::PRICE_OVERRIDE, $item->id, $item->order, $item->name_snapshot,
            (string) $item->override_reason, $names[$item->override_by] ?? null, $item->override_at ?? Carbon::now(),
            ['original_price_kobo' => $item->unit_price_kobo, 'new_price_kobo' => $item->override_price_kobo]))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function finalisedWithException(): array
    {
        $exceptions = FinalisationException::query()->with('creator')->latest('created_at')->limit(self::LIMIT)->get();
        $orders = ServiceOrder::query()->with('customer')->whereKey($exceptions->pluck('service_order_id')->all())->get()->keyBy('id');
        $numbers = Invoice::query()->whereKey($exceptions->pluck('invoice_id')->all())->pluck('number', 'id');

        return $exceptions->map(fn (FinalisationException $exception) => $this->row(Discrepancy::R9, ExceptionReview::FINALISATION_EXCEPTION, $exception->id,
            $orders->get($exception->service_order_id), null, $exception->reason, $exception->creator->name, $exception->created_at,
            ['invoice_number' => $numbers[$exception->invoice_id] ?? null, 'discrepancies' => array_column($exception->discrepancies, 'code')]))->values()->all();
    }

    private function isBilled(OrderItem $item): bool
    {
        $invoice = Invoice::query()->live()->with('currentRevision')->where('service_order_id', $item->service_order_id)->first();

        return $invoice?->currentRevision !== null
            && InvoiceLine::query()->where('invoice_revision_id', $invoice->currentRevision->id)->where('order_item_id', $item->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function row(Discrepancy $code, string $subjectType, int $subjectId, ?ServiceOrder $order, ?string $itemName, string $detail, ?string $by, Carbon $at, array $extra = []): array
    {
        return [
            'code' => $code->value,
            'label' => $code->label(),
            'high_priority' => $code->isHighPriority(),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'order' => $order === null ? null : ['id' => $order->id, 'reference' => $order->reference, 'customer_name' => $order->displayName()],
            'item_name' => $itemName,
            'detail' => $detail,
            'by' => $by,
            'at' => $at->toIso8601String(),
        ] + $extra;
    }
}
