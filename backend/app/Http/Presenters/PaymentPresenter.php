<?php

namespace App\Http\Presenters;

use App\Domain\Documents\Models\DocumentDelivery;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Support\Balances;
use Carbon\CarbonImmutable;

/**
 * API view of the money on a visit (FR-PAY-012): total, paid and balance
 * as separate figures, each payment with its receipt, reversal and
 * transfer check, the refunds, and the emails sent. Reached only with
 * payment.record or order.view_all, which employees do not have (BR-041).
 */
final class PaymentPresenter
{
    public function __construct(private readonly Balances $balances) {}

    /**
     * @return array<string, mixed>
     */
    public function visit(ServiceOrder $order): array
    {
        $order->loadMissing('customer');
        $payments = Payment::query()->with(['receipt', 'reversal.creator', 'latestVerification.decider', 'recorder', 'proof.uploader'])
            ->where('service_order_id', $order->id)->orderBy('id')->get();
        $refunds = Refund::query()->with('creator')->where('service_order_id', $order->id)->orderBy('id')->get();
        $deliveries = DocumentDelivery::query()->where('service_order_id', $order->id)->orderByDesc('id')->limit(20)->get();

        return [
            'order_id' => $order->id,
            'order_status' => $order->status->value,
            ...$this->balances->of($order)->toArray(),
            'payments' => $payments->map(fn (Payment $payment) => $this->payment($payment))->values()->all(),
            'refunds' => $refunds->map(fn (Refund $refund) => $this->refund($refund))->values()->all(),
            'deliveries' => $deliveries->map(fn (DocumentDelivery $delivery) => $this->delivery($delivery))->values()->all(),
            'customer' => [
                'name' => $order->displayName(),
                'email' => $order->customer?->email,
                'whatsapp' => $this->whatsapp($order),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payment(Payment $payment): array
    {
        $reversal = $payment->reversal;
        $verification = $payment->latestVerification;

        return [
            'id' => $payment->id,
            'method' => $payment->method->value,
            'method_label' => $payment->method->label(),
            'amount_kobo' => $payment->amount_kobo,
            'external_reference' => $payment->external_reference,
            'recorded_at' => $payment->recorded_at->toIso8601String(),
            'recorded_by' => ['id' => $payment->recorded_by, 'name' => $payment->recorder->name],
            'business_day' => $payment->business_day,
            'receipt' => $payment->receipt === null ? null : [
                'id' => $payment->receipt->id,
                'number' => $payment->receipt->number,
                'part_payment' => $payment->receipt->part_payment,
            ],
            'reversal' => $reversal === null ? null : [
                'kind' => $reversal->kind->value,
                'reason' => $reversal->reason,
                'by' => $reversal->creator->name,
                'at' => $reversal->created_at->toIso8601String(),
            ],
            'proof' => $payment->proof === null ? null : [
                'name' => $payment->proof->original_name,
                'mime_type' => $payment->proof->mime_type,
                'size_bytes' => $payment->proof->size_bytes,
                'by' => $payment->proof->uploader->name,
            ],
            'transfer_status' => $payment->transferStatus()?->value,
            'verification' => $verification === null ? null : [
                'status' => $verification->status->value,
                'reason' => $verification->reason,
                'by' => $verification->decider->name,
                'at' => $verification->created_at->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function refund(Refund $refund): array
    {
        return [
            'id' => $refund->id,
            'amount_kobo' => $refund->amount_kobo,
            'method' => $refund->method->value,
            'method_label' => $refund->method->label(),
            'reason' => $refund->reason,
            'by' => $refund->creator->name,
            'at' => $refund->created_at->toIso8601String(),
            'business_day' => $refund->business_day,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function receipt(Receipt $receipt): array
    {
        $payment = Payment::query()->with(['reversal.creator', 'latestVerification.decider', 'recorder', 'receipt', 'proof.uploader'])->findOrFail($receipt->payment_id);

        return [
            'id' => $receipt->id,
            'number' => $receipt->number,
            'order' => ['id' => $payment->service_order_id, 'reference' => $receipt->order_reference],
            'invoice_number' => $receipt->invoice_number,
            'customer_name' => $receipt->customer_name,
            'part_payment' => $receipt->part_payment,
            'total_kobo' => $receipt->total_kobo,
            'paid_kobo' => $receipt->net_paid_kobo,
            'balance_kobo' => $receipt->balance_kobo,
            'created_at' => $receipt->created_at->toIso8601String(),
            'payment' => $this->payment($payment),
        ];
    }

    /**
     * An unverified or decided transfer, for the transfers list.
     *
     * @return array<string, mixed>
     */
    public function transfer(Payment $payment): array
    {
        return $this->payment($payment) + [
            'order' => [
                'id' => $payment->service_order_id,
                'reference' => $payment->order->reference,
                'customer_name' => $payment->order->displayName(),
            ],
            'days_waiting' => (int) $payment->recorded_at->diffInDays(CarbonImmutable::now(), true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function delivery(DocumentDelivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'document_type' => $delivery->document_type->value,
            'document_id' => $delivery->document_id,
            'channel' => $delivery->channel,
            'recipient' => $delivery->recipient,
            'status' => $delivery->status->value,
            'error' => $delivery->error,
            'sent_at' => $delivery->sent_at?->toIso8601String(),
            'created_at' => $delivery->created_at?->toIso8601String(),
        ];
    }

    /**
     * The customer's or guest's number in the digits-only form wa.me
     * expects (FR-RCT-005b), or null when none is known.
     */
    private function whatsapp(ServiceOrder $order): ?string
    {
        $phone = $order->customer->phone_e164 ?? $order->guest_phone_e164;

        return $phone === null ? null : ltrim($phone, '+');
    }
}
