<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Documents\Actions\RenderInvoicePdf;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use LogicException;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBills;

/**
 * Issued invoices are read-only (FR-INV-006, FR-INV-012, §7.7.5) and can be
 * found, read and printed (FR-INV-009, FR-INV-010).
 */
class InvoiceTest extends ApiTestCase
{
    use BuildsBills;

    public function test_invoices_are_listed_newest_first_and_found_by_number_or_name(): void
    {
        $salon = $this->salonWithStaff();
        $braid = $this->service($salon['business'], 'Knotless braids', 2_000_000);
        $funke = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $braid->id]], ['guest_name' => 'Funke']);
        $amaka = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $braid->id]], ['guest_name' => 'Amaka']);
        $this->record($salon['ada'], $this->firstItem($funke));
        $this->record($salon['ada'], $this->firstItem($amaka));
        $first = $this->finalise($salon['cashier'], $funke);
        $this->finalise($salon['cashier'], $amaka);

        $this->as($salon['cashier'])->getJson('api/v1/invoices')->assertOk()
            ->assertJsonPath('data.0.order.customer_name', 'Amaka')
            ->assertJsonPath('data.1.total_kobo', 2_000_000)
            ->assertJsonPath('meta.pagination.total', 2);
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[q]=Funke')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', $first->number);
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[q]='.urlencode($first->number))->assertOk()->assertJsonCount(1, 'data');
        $this->as($salon['cashier'])->getJson('api/v1/invoices?filter[from]=2000-01-01&filter[to]=2000-01-02')->assertOk()->assertJsonPath('data', []);
        $this->as($salon['ada'])->getJson("api/v1/invoices/{$first->id}")->assertForbidden();
    }

    public function test_the_pdf_is_a4_with_the_number_lines_tax_and_totals_and_no_staff_names(): void
    {
        $salon = $this->salonWithStaff();
        $this->taxOn($salon['business'], 'exclusive', 750);
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id]], ['guest_name' => 'Funke']);
        $this->record($salon['ada'], $this->firstItem($order));
        $invoice = $this->finalise($salon['cashier'], $order);

        $response = $this->as($salon['cashier'])->get("api/v1/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());

        $data = app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(RenderInvoicePdf::class)->data($invoice));
        $this->assertSame($invoice->number, $data['invoice']['number']);
        $this->assertSame('Funke', $data['invoice']['customer']);
        $this->assertSame('₦20,000.00', $data['lines'][0]['amount']);
        $this->assertSame(['VAT 7.5%', '₦1,500.00', '₦21,500.00', '₦0.00', '₦21,500.00'], [$data['totals']['tax_label'], $data['totals']['tax'], $data['totals']['total'], $data['totals']['paid'], $data['totals']['balance']]);
        $html = view('documents.invoice', $data)->render();
        $this->assertStringNotContainsString('Ada', $html);
    }

    public function test_no_route_changes_an_invoice_or_its_lines(): void
    {
        $writes = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_contains($route->uri(), 'invoice') && array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [])
            ->map(fn (Route $route) => $route->uri())->values()->all();

        // The void marks the invoice Voided and keeps its revisions and lines
        // (FR-INV-015). Corrections go through orders/{order}/amendments,
        // which only ever adds a revision.
        $this->assertSame(['api/v1/invoices/{invoice}/void'], $writes, 'Invoices are created by finalisation only; lines are never added or removed directly.');
    }

    public function test_issued_records_cannot_be_changed_or_deleted_in_code(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id]]);
        $this->record($salon['ada'], $this->firstItem($order));
        $this->finalise($salon['cashier'], $order);

        foreach ([InvoiceRevision::query()->withoutGlobalScopes()->sole(), InvoiceLine::query()->sole()] as $record) {
            $this->assertThrows(fn () => $record->forceFill(['total_kobo' => 1, 'net_kobo' => 1])->save(), LogicException::class);
            $this->assertThrows(fn () => $record->delete(), LogicException::class);
        }

        $credit = LedgerEntry::query()->withoutGlobalScopes()->sole();
        $this->assertThrows(fn () => $credit->forceFill(['allocated_kobo' => 1])->save(), LogicException::class);
        $credit = $credit->fresh() ?? $credit;
        $credit->forceFill(['superseded_at' => now(), 'superseded_reason' => 'test'])->save();
        $this->assertNotNull($credit->refresh()->superseded_at);
    }
}
