<?php

namespace Tests\Concurrency;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Performance\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsSalon;
use Tests\Support\BuildsVisits;

/**
 * Simultaneous finalisations of one visit from separate PHP processes,
 * each with its own database connection (SRS §14.15, §7.7.2).
 */
#[Group('concurrency')]
class FinalisationConcurrencyTest extends ConcurrencyTestCase
{
    use BuildsSalon;
    use BuildsVisits;

    public function test_three_people_finalising_one_visit_at_once_make_one_invoice_and_one_number(): void
    {
        $salon = $this->installSalon();
        $cashiers = array_map(fn () => $this->staffMember($salon['business'], SystemRole::Cashier, withProfile: false), range(1, 3));
        $stylist = $this->staffMember($salon['business'], SystemRole::Employee);
        $order = $this->openVisit($salon['business'], $salon['owner'], [['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id]]);
        $this->record($stylist, $this->firstItem($order));

        $outputs = $this->runWorkersTogether('finalise.php', array_map(
            fn ($cashier) => [(string) $salon['business']->id, (string) $order->id, (string) $cashier->id, '2000000'],
            $cashiers,
        ));

        sort($outputs);
        $this->assertSame(['invoice:INV-'.now()->format('Y').'-00001', 'refused:ORDER_NOT_OPEN', 'refused:ORDER_NOT_OPEN'], $outputs);
        $this->assertSame(1, Invoice::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->count());
        $this->assertSame(1, LedgerEntry::query()->withoutGlobalScopes()->count());
        $this->assertSame(2, (int) DB::table('number_sequences')->where('sequence_key', 'invoice')->value('next_value'), 'One number was taken, so none is lost.');
    }
}
