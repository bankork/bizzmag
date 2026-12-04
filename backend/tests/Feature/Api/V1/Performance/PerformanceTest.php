<?php

namespace Tests\Feature\Api\V1\Performance;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\Models\PaymentMethod;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBonuses;

/**
 * Staff performance (SRS §4.17, §14.1, FR-PERF-010, FR-PERF-011).
 */
class PerformanceTest extends ApiTestCase
{
    use BuildsBonuses;

    /** @var array<string, mixed> */
    private array $salon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->salon = $this->salonWithStaff();
    }

    public function test_scenario_14_1_three_people_on_one_service_share_it_exactly_and_each_took_part_in_all_of_it(): void
    {
        $this->onDay('2026-11-10');
        $this->billedService($this->salon, 2_000_000, [$this->salon['ada'], $this->salon['bisi'], $this->salon['chi']]);
        $this->billedService($this->salon, 500_000, [$this->salon['ada']]);

        $team = $this->as($this->salon['owner'])->getJson('api/v1/performance/team?period=month')->assertOk()->json('data');
        $people = array_column($team['people'], null, 'name');

        $this->assertSame(666_666 + 500_000, $people['Ada']['allocated_kobo'], 'Ada recorded it, so she is primary and takes the rounding remainder.');
        $this->assertSame([666_667, 666_667], [$people['Bisi']['allocated_kobo'], $people['Chi']['allocated_kobo']]);
        $this->assertSame([2_000_000, 2_000_000], [$people['Bisi']['participated_kobo'], $people['Chi']['participated_kobo']]);
        $this->assertSame([2, 1, 1, 2], [$people['Ada']['services'], $people['Ada']['solo'], $people['Ada']['collaborative'], $people['Ada']['customers']]);
        $this->assertSame([2_500_000, 2_500_000, 0, true], [$team['totals']['allocated_kobo'], $team['totals']['net_service_kobo'], $team['totals']['without_work_kobo'], $team['totals']['reconciles']]);
        $this->assertSame(['day' => 'Tue', 'services' => 2], $team['by_weekday'][1], '10 November 2026 is a Tuesday; the shared service counts once.');
        $this->assertSame(2, array_sum(array_column($team['by_weekday'], 'services')));
    }

    public function test_an_employee_sees_only_their_own_figures(): void
    {
        $this->onDay('2026-11-10');
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 3_000_000, [$this->salon['bisi']]);

        $mine = $this->as($this->salon['ada'])->getJson('api/v1/performance/mine?period=today')->assertOk()->json('data.person');
        $this->assertSame(['Ada', 1_000_000, 1], [$mine['name'], $mine['allocated_kobo'], $mine['services']]);
        $this->assertSame([['id' => $mine['by_service'][0]['id'], 'name' => $mine['by_service'][0]['name'], 'services' => 1, 'allocated_kobo' => 1_000_000]], $mine['by_service']);

        $bisi = $this->profileOf($this->salon['bisi'])->id;
        $this->as($this->salon['ada'])->getJson('api/v1/performance/team')->assertForbidden();
        $this->as($this->salon['ada'])->getJson("api/v1/performance/team/{$bisi}")->assertForbidden();
        $this->as($this->salon['supervisor'])->getJson("api/v1/performance/team/{$bisi}?period=today")->assertOk()->assertJsonPath('data.person.allocated_kobo', 3_000_000);
        $this->as($this->salon['cashier'])->getJson('api/v1/performance/mine')->assertOk()->assertJsonPath('data.person', null);
    }

    public function test_my_performance_has_the_last_five_weeks_and_the_same_days_of_the_month_before(): void
    {
        $this->onDay('2026-10-05');
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);
        $this->onDay('2026-10-20');
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);
        $this->onDay('2026-11-02');
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);
        $this->onDay('2026-11-10');
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada'], $this->salon['bisi']]);
        $this->onDay('2026-11-11');

        $mine = $this->as($this->salon['ada'])->getJson('api/v1/performance/mine?period=month')->assertOk()->json('data.person');

        $this->assertSame(['2026-10-12', '2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09'], array_column($mine['weeks'], 'start'));
        $this->assertSame([0, 1, 0, 1, 2], array_column($mine['weeks'], 'services'));
        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-11', 'services' => 1], $mine['previous'], 'November so far is compared with the same days of October.');

        $october = $this->as($this->salon['ada'])->getJson('api/v1/performance/mine?from=2026-10-01&to=2026-10-31')->json('data.person.previous');
        $this->assertSame(['from' => '2026-09-01', 'to' => '2026-09-30', 'services' => 0], $october, 'A whole month is compared with the whole month before.');
    }

    public function test_collected_contribution_follows_what_has_been_paid_on_the_bill(): void
    {
        $this->onDay('2026-11-10');
        $order = $this->billedService($this->salon, 4_000_000, [$this->salon['ada']]);
        $this->pay($this->salon['cashier'], $order, 1_000_000, PaymentMethod::Pos);

        $this->as($this->salon['ada'])->getJson('api/v1/performance/mine?period=today')
            ->assertJsonPath('data.person.allocated_kobo', 4_000_000)->assertJsonPath('data.person.collected_kobo', 1_000_000);
    }

    public function test_an_amended_past_bill_stays_on_its_first_day_so_both_months_still_add_up(): void
    {
        $this->onDay('2026-10-28');
        $order = $this->billedService($this->salon, 3_000_000, [$this->salon['ada']]);

        $this->onDay('2026-11-04');
        $item = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->sole();
        $this->as($this->salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())->postJson("api/v1/orders/{$order->id}/amendments", [
            'reason' => 'Agreed a lower price for the length',
            'prices' => [['order_item_id' => $item->id, 'price_kobo' => 2_500_000]],
            'displayed_total_kobo' => 2_500_000,
        ])->assertCreated();

        $october = $this->as($this->salon['owner'])->getJson('api/v1/performance/team?from=2026-10-01&to=2026-10-31')->json('data');
        $november = $this->as($this->salon['owner'])->getJson('api/v1/performance/team?from=2026-11-01&to=2026-11-30')->json('data');
        $revenue = $this->as($this->salon['owner'])->getJson('api/v1/reports/revenue?from=2026-10-01&to=2026-10-31')->json('data.totals');

        $this->assertSame([2_500_000, 2_500_000, true], [$october['totals']['allocated_kobo'], $october['totals']['net_service_kobo'], $october['totals']['reconciles']]);
        $this->assertSame(2_500_000, $revenue['billed_kobo']);
        $this->assertSame([0, 0], [$november['totals']['allocated_kobo'], $november['totals']['net_service_kobo']]);
    }

    public function test_a_voided_bill_no_longer_counts(): void
    {
        $this->onDay('2026-11-10');
        $order = $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);
        $invoice = Invoice::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->sole();

        $this->as($this->salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/invoices/{$invoice->id}/void", ['reason' => 'Billed to the wrong visit'])->assertOk();

        $this->as($this->salon['owner'])->getJson('api/v1/performance/team?period=today')
            ->assertJsonPath('data.totals.allocated_kobo', 0)->assertJsonPath('data.totals.reconciles', true);
    }

    public function test_work_on_a_visit_not_billed_yet_is_shown_apart_as_provisional(): void
    {
        $this->onDay('2026-11-10');
        $service = $this->service($this->salon['business'], 'Wash and set', 800_000);
        $order = $this->openVisit($this->salon['business'], $this->salon['cashier'], [['catalogue_item_id' => $service->id]]);
        $this->record($this->salon['ada'], $this->firstItem($order), [$this->salon['bisi']]);

        $mine = $this->as($this->salon['ada'])->getJson('api/v1/performance/mine?period=today')->json('data.person');

        $this->assertSame([0, 0], [$mine['services'], $mine['allocated_kobo']]);
        $this->assertSame(['services' => 1, 'value_kobo' => 800_000, 'estimated_share_kobo' => 400_000], $mine['provisional']);
    }

    public function test_the_team_download_is_csv_with_participated_value_left_out_of_the_totals(): void
    {
        $this->onDay('2026-11-10');
        $this->billedService($this->salon, 2_000_000, [$this->salon['ada'], $this->salon['bisi']]);

        $csv = $this->as($this->salon['owner'])->get('api/v1/performance/team?period=today&format=csv')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $lines = array_map(fn (string $line) => str_getcsv($line, escape: ''), explode("\n", trim(substr((string) $csv, 3))));

        $this->assertSame(['Total', '2', '0', '2', '2', '20000.00', '0.00', ''], end($lines));
        $this->assertSame('20000.00', $lines[1][7]);
    }
}
