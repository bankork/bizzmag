<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Support\PaidSoFar;
use App\Domain\Business\Actions\UpdateLogo;
use App\Domain\Business\Models\Business;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tax\TaxMode;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The A4 invoice (FR-INV-004, FR-INV-010, FR-RCT-008). Generated on
 * request and never stored. Shows the customer's name only and no staff
 * names (P4 Q4). Blade escapes everything it prints.
 */
final class RenderInvoicePdf
{
    public function __construct(private readonly PaidSoFar $paid) {}

    public function __invoke(Invoice $invoice): string
    {
        // Only the characters used are embedded, which keeps the file small
        // enough to share on WhatsApp.
        return Pdf::setOption('isFontSubsettingEnabled', true)->loadView('documents.invoice', $this->data($invoice))->setPaper('a4')->output();
    }

    /**
     * Everything the template prints.
     *
     * @return array<string, mixed>
     */
    public function data(Invoice $invoice): array
    {
        /** @var InvoiceRevision $revision */
        $revision = $invoice->currentRevision()->with('lines')->firstOrFail();
        $order = ServiceOrder::query()->with('customer')->findOrFail($invoice->service_order_id);
        $business = Business::query()->findOrFail($invoice->business_id);
        $paid = $this->paid->forOrder($order->id);

        return [
            'business' => [
                'name' => $business->name,
                'address' => $business->address,
                'phone' => $business->phone,
                'email' => $business->email,
                'footer' => $business->invoice_footer,
                'logo' => $this->logo($business),
            ],
            'invoice' => [
                'number' => $revision->revision_no > 1 ? $invoice->number.'-R'.$revision->revision_no : $invoice->number,
                'date' => CarbonImmutable::parse($revision->business_day)->format('j F Y'),
                'visit' => $order->reference,
                'customer' => $order->displayName(),
            ],
            'lines' => $revision->lines->map(fn ($line) => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => self::naira($line->unit_price_kobo),
                'discount' => $line->line_discount_kobo > 0 ? self::naira($line->line_discount_kobo) : '',
                'amount' => self::naira($line->line_value_kobo - $line->line_discount_kobo),
            ])->all(),
            'totals' => [
                'subtotal' => self::naira($revision->subtotal_kobo),
                'line_discounts' => $revision->line_discount_kobo > 0 ? self::naira($revision->line_discount_kobo) : null,
                'invoice_discount' => $revision->invoice_discount_kobo > 0 ? self::naira($revision->invoice_discount_kobo) : null,
                'invoice_discount_label' => $revision->invoice_discount_kind === 'percent'
                    ? 'Discount on the bill ('.self::percent((int) $revision->invoice_discount_value).')'
                    : 'Discount on the bill',
                'tax' => $revision->tax_enabled && $revision->tax_kobo > 0 ? self::naira($revision->tax_kobo) : null,
                'tax_label' => $revision->tax_name.' '.self::percent($revision->tax_rate_bp).($revision->tax_mode === TaxMode::Inclusive ? ' (included in prices)' : ''),
                'total' => self::naira($revision->total_kobo),
                'paid' => self::naira($paid),
                'balance' => self::naira(max(0, $revision->total_kobo - $paid)),
            ],
        ];
    }

    public static function naira(int $kobo): string
    {
        return '₦'.number_format(intdiv($kobo, 100)).'.'.str_pad((string) ($kobo % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function percent(int $basisPoints): string
    {
        $whole = intdiv($basisPoints, 100);
        $fraction = rtrim(str_pad((string) ($basisPoints % 100), 2, '0', STR_PAD_LEFT), '0');

        return $whole.($fraction === '' ? '' : '.'.$fraction).'%';
    }

    private function logo(Business $business): ?string
    {
        if ($business->logo_path === null || ! Storage::disk(UpdateLogo::DISK)->exists($business->logo_path)) {
            return null;
        }

        $mime = Storage::disk(UpdateLogo::DISK)->mimeType($business->logo_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk(UpdateLogo::DISK)->get($business->logo_path));
    }
}
