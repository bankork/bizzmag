<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Performance\Models\LedgerEntry;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBills;

/**
 * The financial invariants (SRS §7.5, §7.6.3, §7.6.4) on invoices that were
 * really finalised and saved, over random visits: random prices,
 * quantities, products, discounts, tax mode and number of people.
 */
class InvoiceInvariantsTest extends ApiTestCase
{
    use BuildsBills;

    private const VISITS = 40;

    public function test_saved_invoices_and_credit_obey_every_invariant(): void
    {
        mt_srand(20261127);
        $salon = $this->salonWithStaff();
        $this->taxOn($salon['business'], mt_rand(0, 1) === 1 ? 'inclusive' : 'exclusive', 750);
        $staff = [$salon['ada'], $salon['bisi'], $salon['chi']];
        $services = array_map(fn (int $i) => $this->service($salon['business'], "Service {$i}", mt_rand(1, 50) * 50_000 + mt_rand(0, 99), ['taxable' => $i !== 2, 'allocation_method' => $i % 2 === 0 ? 'equal' : 'primary_assistant', 'primary_share_bp' => 6000]), range(1, 5));
        $product = $this->product($salon['business'], 'Hair cream', 350_000);

        for ($visit = 0; $visit < self::VISITS; $visit++) {
            $specs = array_map(fn () => ['catalogue_item_id' => $services[array_rand($services)]->id], range(1, mt_rand(1, 4)));

            if (mt_rand(0, 2) === 0) {
                $specs[] = ['catalogue_item_id' => $product->id, 'quantity' => mt_rand(1, 3)];
            }

            $order = $this->openVisit($salon['business'], $salon['cashier'], $specs);
            $items = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get();

            foreach ($items->filter(fn (OrderItem $item) => $item->isService()) as $item) {
                shuffle($staff);
                $this->record($staff[0], $item, array_slice($staff, 1, mt_rand(0, 2)));

                if (mt_rand(0, 2) === 0) {
                    $this->discount($salon['owner'], $order, $item->id, mt_rand(0, 1) === 1 ? DiscountKind::Percent : DiscountKind::Fixed, mt_rand(1, 3000));
                }
            }

            if (mt_rand(0, 1) === 1) {
                $this->discount($salon['owner'], $order, null, DiscountKind::Percent, mt_rand(1, 5000));
            }

            $this->finalise($salon['cashier'], $order);
        }

        $revisions = InvoiceRevision::query()->withoutGlobalScopes()->with('lines')->get();
        $this->assertCount(self::VISITS, $revisions);

        foreach ($revisions as $revision) {
            $lines = $revision->lines;
            $this->assertSame($revision->invoice_discount_kobo, (int) $lines->sum('invoice_discount_share_kobo'), 'I-1: the bill discount is spread exactly.');
            $this->assertSame($revision->total_kobo, (int) $lines->sum('line_total_kobo'), 'The total is the sum of line totals.');
            $this->assertSame($revision->subtotal_kobo, (int) $lines->sum('line_value_kobo'));
            $this->assertSame($revision->tax_kobo, (int) $lines->sum('tax_kobo'));

            foreach ($lines as $line) {
                $discounted = $line->line_value_kobo - $line->line_discount_kobo - $line->invoice_discount_share_kobo;
                $this->assertGreaterThanOrEqual(0, $discounted, 'I-4 and FR-DIS-006: no line below zero.');
                $expected = $revision->tax_mode->value === 'inclusive' ? $discounted : $line->net_kobo + $line->tax_kobo;
                $this->assertSame($expected, $line->line_total_kobo, 'I-2 and I-3.');
                $this->assertSame($line->net_kobo + $line->tax_kobo, $revision->tax_mode->value === 'inclusive' ? $line->line_total_kobo : $line->line_total_kobo);

                $credit = LedgerEntry::query()->withoutGlobalScopes()->where('invoice_line_id', $line->id)->current()->get();

                if ($line->type->value === 'product') {
                    $this->assertCount(0, $credit, 'Products earn no credit.');

                    continue;
                }

                $this->assertSame($line->net_kobo, (int) $credit->sum('allocated_kobo'), 'I-5: the credit adds up to the line net.');
                $this->assertSame(10_000, (int) $credit->sum('share_bp'), 'BR-010: shares add up to 100%.');
                $this->assertSame(1, $credit->where('is_primary', true)->count());
            }
        }

        $this->assertSame(
            (int) InvoiceLine::query()->where('type', 'service')->sum('net_kobo'),
            (int) LedgerEntry::query()->withoutGlobalScopes()->current()->sum('allocated_kobo'),
            'The ledger total equals the billed service line nets.',
        );
    }
}
