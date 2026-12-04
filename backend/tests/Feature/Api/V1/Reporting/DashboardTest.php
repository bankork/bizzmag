<?php

namespace Tests\Feature\Api\V1\Reporting;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Payments\Models\PaymentMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * The owner dashboard and the financial reports (FR-DASH-001 to 016,
 * BR-050): billed equals the sum of invoices, every dashboard figure equals
 * its report (FR-DASH-010), periods follow the salon's clock, and CSV
 * downloads cannot carry formulas. A randomised check over the demo
 * history compares the figures with the saved records.
 */
class DashboardTest extends ApiTestCase
{
    use BuildsClosings;

    public function test_billed_is_the_sum_of_live_invoices_collected_nets_reversals_and_refunds_and_the_dashboard_equals_the_reports(): void
    {
        $salon = $this->salonWithStaff();
        $paid = $this->billedVisit($salon);
        $part = $this->billedVisit($salon, 'Bola');
        $voided = $this->billedVisit($salon, 'Ronke');
        $this->pay($salon['cashier'], $paid, 3_000_000, PaymentMethod::Pos);
        $cash = $this->pay($salon['cashier'], $part, 1_000_000);
        $this->pay($salon['cashier'], $part, 500_000, PaymentMethod::Transfer, 'GTB BOLA');
        $this->refund($salon['supervisor'], $paid, 200_000);
        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$cash->id}/reverse", ['reason' => 'Entered on the wrong visit'])->assertOk();
        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson('api/v1/invoices/'.Invoice::query()->withoutGlobalScopes()->where('service_order_id', $voided->id)->value('id').'/void', ['reason' => 'Billed under the wrong name'])->assertOk();

        $liveTotal = (int) InvoiceRevision::query()->withoutGlobalScopes()
            ->whereIn('invoice_id', Invoice::query()->withoutGlobalScopes()->where('status', '!=', 'voided')->select('id'))->sum('total_kobo');
        $this->assertSame(6_000_000, $liveTotal);

        $dashboard = $this->as($salon['owner'])->getJson('api/v1/dashboard?period=today')->assertOk();
        $dashboard->assertJsonPath('data.figures.billed_kobo', $liveTotal)
            ->assertJsonPath('data.figures.invoices', 2)
            ->assertJsonPath('data.figures.collected_kobo', 3_000_000 + 1_000_000 + 500_000 - 200_000 - 1_000_000)
            ->assertJsonPath('data.figures.outstanding_kobo', 200_000 + 3_000_000 - 500_000)
            ->assertJsonPath('data.by_method.cash.reversed_kobo', 1_000_000)
            ->assertJsonPath('data.by_method.cash.refunded_kobo', 200_000)
            ->assertJsonPath('data.outstanding_by_age.0.invoices', 2);

        $revenue = $this->as($salon['owner'])->getJson('api/v1/reports/revenue?period=today')->assertOk();
        $payments = $this->as($salon['owner'])->getJson('api/v1/reports/payments?period=today')->assertOk();
        $outstanding = $this->as($salon['owner'])->getJson('api/v1/reports/outstanding?period=today')->assertOk();
        $this->assertSame($dashboard->json('data.figures.billed_kobo'), $revenue->json('data.totals.billed_kobo'));
        $this->assertSame($dashboard->json('data.figures.collected_kobo'), $revenue->json('data.totals.collected_kobo'));
        $this->assertSame($dashboard->json('data.figures.collected_kobo'), $payments->json('data.totals.collected_kobo'));
        $this->assertSame($dashboard->json('data.figures.outstanding_kobo'), $outstanding->json('data.totals.balance_kobo'));
        $this->assertSame(['Funke', 'Bola'], array_column($outstanding->json('data.rows'), 'customer_name'));
    }

    public function test_on_the_demo_history_every_random_period_matches_the_records_and_the_reports(): void
    {
        config(['demo.history_days' => 8]);
        $this->artisan('app:demo')->assertSuccessful();
        $owner = User::query()->where('email', 'adunni@adunni.test')->firstOrFail();
        $today = CarbonImmutable::now('Africa/Lagos')->startOfDay();
        $invoices = DB::table('invoices')->where('status', '!=', 'voided')->get()->map(fn ($invoice) => [
            'day' => DB::table('invoice_revisions')->where('invoice_id', $invoice->id)->where('revision_no', 1)->value('business_day'),
            'total' => (int) DB::table('invoice_revisions')->where('invoice_id', $invoice->id)->where('revision_no', $invoice->current_revision_no)->value('total_kobo'),
        ]);
        $payments = DB::table('payments')->get(['id', 'business_day', 'amount_kobo']);
        $reversals = DB::table('payment_reversals')->get(['payment_id', 'business_day']);
        $refunds = DB::table('refunds')->get(['business_day', 'amount_kobo']);
        $this->assertGreaterThan(20, $invoices->count(), 'the demo history should have bills to compare');

        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);

        for ($round = 0; $round < 6; $round++) {
            $from = $today->subDays(mt_rand(0, 10))->toDateString();
            $to = max($from, $today->subDays(mt_rand(0, 10))->toDateString());
            $in = fn ($day) => $day >= $from && $day <= $to;
            $billed = $invoices->filter(fn ($invoice) => $in($invoice['day']))->sum('total');
            $collected = $payments->filter(fn ($payment) => $in($payment->business_day))->sum('amount_kobo')
                - $reversals->filter(fn ($reversal) => $in($reversal->business_day))->sum(fn ($reversal) => $payments->firstWhere('id', $reversal->payment_id)->amount_kobo)
                - $refunds->filter(fn ($refund) => $in($refund->business_day))->sum('amount_kobo');
            $context = "seed {$seed}, {$from} to {$to}";

            $dashboard = $this->as($owner)->getJson("api/v1/dashboard?from={$from}&to={$to}")->assertOk();
            $this->assertSame($billed, $dashboard->json('data.figures.billed_kobo'), $context);
            $this->assertSame($collected, $dashboard->json('data.figures.collected_kobo'), $context);
            $this->assertSame($billed, $this->getJson("api/v1/reports/revenue?from={$from}&to={$to}")->json('data.totals.billed_kobo'), $context);
            $this->assertSame($collected, $this->getJson("api/v1/reports/payments?from={$from}&to={$to}")->json('data.totals.collected_kobo'), $context);

            // FR-PERF-010: staff credit adds up to service revenue for the period, and the dashboard agrees with team performance.
            $team = $this->getJson("api/v1/performance/team?from={$from}&to={$to}")->assertOk()->json('data.totals');
            $this->assertTrue($team['reconciles'], $context);
            $this->assertSame($team['allocated_kobo'], $dashboard->json('data.staff.allocated_kobo'), $context);
            $this->assertSame($team['services'], $dashboard->json('data.staff.services'), $context);
        }
    }

    public function test_a_corrected_bill_counts_at_its_new_total_on_the_day_it_was_first_billed(): void
    {
        $salon = $this->salonWithStaff();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Africa/Lagos'));
        $order = $this->billedVisit($salon);
        $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00', 'Africa/Lagos'));
        $pedicure = $order->items()->withoutGlobalScopes()->orderBy('id')->get()->last();

        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/amendments", ['reason' => 'Pedicure not done', 'remove' => [$pedicure->id], 'displayed_total_kobo' => 2_000_000])->assertCreated();

        $this->as($salon['owner'])->getJson('api/v1/reports/revenue?from=2026-11-20&to=2026-11-25')->assertOk()
            ->assertJsonPath('data.totals.billed_kobo', 2_000_000)
            ->assertJsonPath('data.rows.5.day', '2026-11-20')
            ->assertJsonPath('data.rows.5.billed_kobo', 2_000_000)
            ->assertJsonPath('data.rows.0.billed_kobo', 0);
    }

    public function test_money_belongs_to_the_salon_day_it_happened_on_at_midnight_lagos(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->visitToPay($salon);
        $this->travelTo(CarbonImmutable::parse('2026-11-24 23:59', 'Africa/Lagos'));
        $this->pay($salon['cashier'], $order, 100_000);
        $this->travelTo(CarbonImmutable::parse('2026-11-25 00:01', 'Africa/Lagos'));
        $this->pay($salon['cashier'], $order, 200_000);

        $this->as($salon['owner'])->getJson('api/v1/reports/revenue?from=2026-11-24&to=2026-11-25')->assertOk()
            ->assertJsonPath('data.rows.0.day', '2026-11-25')
            ->assertJsonPath('data.rows.0.collected_kobo', 200_000)
            ->assertJsonPath('data.rows.1.collected_kobo', 100_000);
        $this->as($salon['owner'])->getJson('api/v1/dashboard?period=today')->assertOk()->assertJsonPath('data.figures.collected_kobo', 200_000);
        $this->as($salon['owner'])->getJson('api/v1/dashboard?period=week')->assertOk()
            ->assertJsonPath('data.period.from', '2026-11-23')
            ->assertJsonPath('data.figures.collected_kobo', 300_000);
    }

    public function test_the_review_queue_lists_shortfalls_rejected_transfers_refunds_and_reviewing_takes_one_off_the_list(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->billedVisit($salon);
        $transfer = $this->pay($salon['cashier'], $order, 1_000_000, PaymentMethod::Transfer, 'KUDA ADA');
        $this->pay($salon['cashier'], $order, 1_000_000);
        $this->refund($salon['supervisor'], $order, 100_000);
        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$transfer->id}/reject-transfer", ['reason' => 'Not in the account'])->assertOk();
        $closing = $this->closingOf($salon['cashier']);
        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 800_000, 'declared_pos_kobo' => 0, 'transfers_confirmed' => true, 'note' => 'Short'])->assertOk();

        $list = $this->as($salon['owner'])->getJson('api/v1/exceptions?filter[reviewed]=no')->assertOk()->json('data');
        $kinds = array_column($list, 'subject_type');
        $this->assertContains('closing_discrepancy', $kinds);
        $this->assertContains('rejected_transfer', $kinds);
        $this->assertContains('refund', $kinds);

        // The list is paged: two pages of one hold the first two rows, in the same order.
        $pageTwo = $this->as($salon['owner'])->getJson('api/v1/exceptions?filter[reviewed]=no&per_page=1&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination.total', count($list));
        $this->assertSame($list[1]['subject_id'], $pageTwo->json('data.0.subject_id'));

        $this->as($salon['owner'])->postJson('api/v1/exceptions/review', ['subject_type' => 'closing_discrepancy', 'subject_id' => $closing->id, 'note' => 'Spoke to Kemi'])->assertCreated();

        // Each tab's size comes with any page, and the money tab holds only money and closings.
        $money = $this->as($salon['owner'])->getJson('api/v1/exceptions?filter[reviewed]=no&filter[group]=money')->assertOk();
        $money->assertJsonPath('meta.counts.to_review', count($list) - 1)
            ->assertJsonPath('meta.counts.reviewed', 1)
            ->assertJsonPath('meta.summary.reviewed_this_week', 1)
            ->assertJsonPath('meta.summary.reviewers', [$salon['owner']->name]);
        $this->assertNotContains('closing_discrepancy', array_column($money->json('data'), 'subject_type'));
        $this->assertContains('refund', array_column($money->json('data'), 'subject_type'));
        $this->assertSame($money->json('meta.counts.money'), $money->json('meta.pagination.total'));
        $this->as($salon['owner'])->getJson('api/v1/exceptions?filter[group]=other')->assertUnprocessable();

        $this->as($salon['owner'])->getJson('api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.attention.count', count($list) - 1)
            ->assertJsonPath('data.closings.discrepancy_kobo', -200_000)
            ->assertJsonPath('data.transfers.rejected', 1);
        $this->as($salon['owner'])->postJson('api/v1/exceptions/review', ['subject_type' => 'refund', 'subject_id' => 999_999])->assertNotFound();
    }

    public function test_an_unconfirmed_transfer_past_the_alert_period_is_reported(): void
    {
        $salon = $this->salonWithStaff();
        $this->travelTo(now()->subDays(3));
        $this->pay($salon['cashier'], $this->visitToPay($salon), 700_000, PaymentMethod::Transfer, 'OPAY TEMI');
        $this->travelBack();
        $this->pay($salon['cashier'], $this->visitToPay($salon), 500_000, PaymentMethod::Transfer, 'GTB TODAY');

        $this->as($salon['owner'])->getJson('api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.transfers.unverified', 1)
            ->assertJsonPath('data.transfers.oldest.0.external_reference', 'OPAY TEMI')
            ->assertJsonPath('data.transfers.oldest.0.days_waiting', 3);
        $this->as($salon['owner'])->getJson('api/v1/reports/transfers')->assertOk()->assertJsonCount(1, 'data.rows');
    }

    public function test_a_csv_download_has_naira_figures_and_cannot_carry_a_formula(): void
    {
        $salon = $this->salonWithStaff();
        $this->billedVisit($salon, '=HYPERLINK("http://bad.example","Click")');

        $response = $this->as($salon['owner'])->get('api/v1/reports/outstanding?format=csv')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->getContent();

        $this->assertIsString($csv);
        $this->assertStringContainsString('Invoice,Visit,Customer,"Billed on","Days owed",Total,Paid,Balance', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://bad.example\"\",\"\"Click\"\")\"", $csv);
        $this->assertStringContainsString(',30000.00,0.00,30000.00', $csv);
        $this->assertStringContainsString('Total,,,,,30000.00,0.00,30000.00', $csv);
    }

    public function test_who_sees_what_and_a_custom_range_is_at_most_a_year(): void
    {
        $salon = $this->salonWithStaff();

        $this->as($salon['cashier'])->getJson('api/v1/dashboard')->assertForbidden();
        $this->as($salon['cashier'])->getJson('api/v1/reports/revenue')->assertForbidden();
        $this->as($salon['supervisor'])->getJson('api/v1/dashboard')->assertOk();
        $this->as($salon['supervisor'])->getJson('api/v1/reports/payments')->assertOk();
        $this->as($salon['supervisor'])->getJson('api/v1/audit')->assertForbidden();
        $this->as($salon['owner'])->getJson('api/v1/reports/revenue?from=2025-01-01&to=2026-06-01')->assertStatus(422);
        $this->as($salon['owner'])->getJson('api/v1/reports/unknown')->assertNotFound();
    }
}
