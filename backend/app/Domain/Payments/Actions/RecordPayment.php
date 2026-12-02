<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Business\Settings\BusinessSettings;
use App\Domain\Business\Settings\NumberFormat;
use App\Domain\Orders\Exceptions\OrderNotOpen;
use App\Domain\Orders\Models\OrderStatus;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Orders\Support\EloquentOrderLock;
use App\Domain\Payments\Exceptions\AmountExceedsBalance;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Payments\Support\Balances;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Payments\Support\ClosingGuard;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Sequences\Sequence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records money received for a visit and issues its receipt (FR-PAY-001,
 * FR-PAY-008, FR-RCT-001 to 003, SRS §6.6 → Recorded).
 *
 * Open visits take part payments; at finalisation they count towards the
 * invoice with no action by anyone. Billed visits take payments up to the
 * balance. Cancelled visits take nothing. The amount must be above zero
 * and no more than the balance; change given back for cash is not
 * recorded.
 *
 * Lock order: the visit, then the receipt sequence. The receipt snapshot
 * (totals and balance after this payment) is written in the same
 * transaction, so it never changes later (FR-RCT-006). Transfers start
 * Unverified (FR-PAY-013).
 */
final class RecordPayment
{
    public const SEQUENCE_KEY = 'receipt';

    public function __construct(
        private readonly EloquentOrderLock $orders,
        private readonly Balances $balances,
        private readonly ClosingGuard $closings,
        private readonly BusinessClock $clock,
        private readonly Sequence $sequence,
        private readonly BusinessSettings $settings,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, ServiceOrder $order, PaymentMethod $method, int $amountKobo, ?string $externalReference): Payment
    {
        return DB::transaction(function () use ($actor, $order, $method, $amountKobo, $externalReference): Payment {
            $order = $this->orders->lock($order->id);

            if ($order->status === OrderStatus::Cancelled) {
                throw new OrderNotOpen('This visit was cancelled, so it cannot take payments.');
            }

            $businessDay = $this->clock->today($order->business_id);
            $this->closings->ensureOpen($actor, $order->business_id, $businessDay);

            $balance = $this->balances->of($order);

            if ($amountKobo <= 0 || $amountKobo > $balance->balanceKobo()) {
                throw new AmountExceedsBalance(context: ['balance_kobo' => $balance->balanceKobo()]);
            }

            $now = CarbonImmutable::now();
            $payment = Payment::query()->create([
                'service_order_id' => $order->id,
                'method' => $method,
                'amount_kobo' => $amountKobo,
                'external_reference' => $externalReference,
                'recorded_by' => $actor->id,
                'recorded_at' => $now,
                'business_day' => $businessDay,
            ]);

            $invoice = Invoice::query()->live()->where('service_order_id', $order->id)->first();
            $netPaid = $balance->netPaidKobo + $amountKobo;
            $receipt = Receipt::query()->create([
                'payment_id' => $payment->id,
                'number' => $this->number($order->business_id),
                'order_reference' => $order->reference,
                'invoice_number' => $invoice?->numberFor($invoice->current_revision_no),
                'invoice_revision_no' => $invoice?->current_revision_no,
                'customer_name' => $order->load('customer')->displayName(),
                'part_payment' => $order->isOpen(),
                'total_kobo' => $balance->totalKobo,
                'net_paid_kobo' => $netPaid,
                'balance_kobo' => max(0, $balance->totalKobo - $netPaid),
            ]);

            $this->audit->record(new AuditEntry('payment.recorded', 'payment', $payment->id, after: [
                'method' => $method->value,
                'amount_kobo' => $amountKobo,
                'external_reference' => $externalReference,
                'receipt_number' => $receipt->number,
                'part_payment' => $receipt->part_payment,
                'balance_kobo' => $receipt->balance_kobo,
            ], actorId: $actor->id, orderId: $order->id));

            return $payment->setRelation('receipt', $receipt);
        }, 3);
    }

    private function number(int $businessId): string
    {
        $format = (string) $this->settings->get('numbering.receipt');
        $local = $this->clock->now($businessId);
        $value = $this->sequence->next(self::SEQUENCE_KEY, NumberFormat::period($format, $local), $businessId);

        return NumberFormat::render($format, $local, $value);
    }
}
