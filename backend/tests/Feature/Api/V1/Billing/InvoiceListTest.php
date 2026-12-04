<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\PaymentMethod;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * The invoice list (FR-INV-009, FR-PAY-012): tabs by payment state with
 * their counts, how it was paid, the period, the services on each bill,
 * and the money figures above the list.
 */
class InvoiceListTest extends ApiTestCase
{
    use BuildsClosings;

    public function test_tabs_methods_periods_and_figures(): void
    {
        $salon = $this->salonWithStaff();
        $paid = $this->billedVisit($salon);
        $part = $this->billedVisit($salon, 'Bola');
        $unpaid = $this->billedVisit($salon, 'Ronke');
        $refunded = $this->billedVisit($salon, 'Tolu');
        $this->pay($salon['cashier'], $paid, 3_000_000, PaymentMethod::Pos);
        $this->pay($salon['cashier'], $part, 1_000_000);
        $this->pay($salon['cashier'], $refunded, 3_000_000, PaymentMethod::Transfer, 'GTB TOLU');
        $this->refund($salon['supervisor'], $refunded, 500_000);

        // The unpaid bill is three weeks old.
        $this->billedDaysAgo($unpaid, 21);

        $list = $this->as($salon['cashier'])->getJson('api/v1/invoices')->assertOk();
        $list->assertJsonPath('meta.counts', ['all' => 4, 'unpaid' => 1, 'part_paid' => 2, 'paid' => 1, 'refunded' => 1])
            ->assertJsonPath('meta.summary.billed_kobo', 12_000_000)
            ->assertJsonPath('meta.summary.paid_kobo', 3_000_000 + 1_000_000 + 2_500_000)
            ->assertJsonPath('meta.summary.owed_kobo', 2_000_000 + 3_000_000 + 500_000)
            ->assertJsonPath('meta.summary.overdue.invoices', 1)
            ->assertJsonPath('meta.summary.overdue.balance_kobo', 3_000_000)
            ->assertJsonPath('data.0.items', ['Knotless braids', 'Pedicure']);

        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[payment]=unpaid')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.order.customer_name', 'Ronke')
            ->assertJsonPath('meta.summary.view.balance_kobo', 3_000_000);
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[payment]=part_paid')->assertOk()
            ->assertJsonPath('data.*.order.customer_name', ['Tolu', 'Bola']);
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[payment]=paid')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.order.customer_name', 'Funke');
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[method]=transfer')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.order.customer_name', 'Tolu');
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[period]=today')->assertOk()
            ->assertJsonPath('meta.counts.all', 3)->assertJsonPath('meta.summary.overdue.invoices', 1);
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[payment]=voided')->assertStatus(422);
    }

    public function test_one_invoice_shows_the_salon_and_who_did_the_work(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->billedVisit($salon);
        $invoiceId = $this->getInvoiceId($order);

        $this->as($salon['cashier'])->getJson("api/v1/invoices/{$invoiceId}")->assertOk()
            ->assertJsonPath('data.salon.name', $salon['business']->name)
            ->assertJsonPath('data.served_by', ['Ada', 'Bisi'])
            ->assertJsonPath('data.customer', null);
    }

    private function getInvoiceId(ServiceOrder $order): int
    {
        return (int) Invoice::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->value('id');
    }

    private function billedDaysAgo(ServiceOrder $order, int $days): void
    {
        $day = now('Africa/Lagos')->subDays($days)->toDateString();
        InvoiceRevision::query()->withoutGlobalScopes()
            ->whereIn('invoice_id', fn ($invoice) => $invoice->select('id')->from('invoices')->where('service_order_id', $order->id))
            ->update(['business_day' => $day]);
    }
}
