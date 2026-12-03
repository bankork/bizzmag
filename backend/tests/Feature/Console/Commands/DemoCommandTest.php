<?php

namespace Tests\Feature\Console\Commands;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Business\Models\Business;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Catalogue\Models\ItemType;
use App\Domain\Catalogue\Models\SplitMethod;
use App\Domain\Customers\Models\Customer;
use App\Domain\Execution\Models\Execution;
use App\Domain\Notifications\Models\InAppNotification;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Payments\Support\Balances;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoBonuses;
use Database\Seeders\Demo\DemoSeeder;
use Database\Seeders\Demo\Support\DemoData;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The 90-day history has its own test with a short history; these
        // tests look at the salon, the price list and this morning only.
        config(['demo.history_days' => 0]);
    }

    public function test_seeds_the_demo_staff_accounts(): void
    {
        $this->artisan('app:demo')
            ->expectsOutputToContain('Demo salon loaded: Adunni Hair & Beauty Studio')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 12);
        $this->assertDatabaseHas('users', ['email' => 'chiamaka@adunni.test', 'name' => 'Chiamaka Eze']);
    }

    public function test_every_demo_staff_member_has_their_role_a_phone_and_a_salon(): void
    {
        $this->artisan('app:demo')->assertSuccessful();

        $business = Business::query()->sole();
        $roles = app(CurrentBusiness::class)->within($business->id, fn () => User::query()
            ->with('roles')->orderBy('id')->get()
            ->mapWithKeys(fn (User $user) => [$user->email => $user->roles->pluck('system_key')->all()])
            ->all());

        $this->assertSame(['owner'], $roles['adunni@adunni.test']);
        $this->assertSame(['supervisor'], $roles['ngozi@adunni.test']);
        $this->assertSame(['cashier'], $roles['kemi@adunni.test']);
        $this->assertSame(['employee'], $roles['precious@adunni.test']);
        $this->assertSame(0, User::query()->whereNull('phone')->count());
        $this->assertDatabaseCount('business_user', 12);
        $this->assertDatabaseCount('employee_profiles', 10);
        $this->assertDatabaseHas('tax_settings', ['business_id' => $business->id, 'enabled' => false]);
        $this->assertDatabaseHas('employee_profiles', ['display_name' => 'Precious', 'job_title' => 'Apprentice']);
    }

    public function test_running_twice_does_not_duplicate_anything(): void
    {
        $this->artisan('app:demo')->assertSuccessful();
        $phones = User::query()->orderBy('id')->pluck('phone')->all();
        $this->artisan('app:demo')->assertSuccessful();

        $this->assertDatabaseCount('users', 12);
        $this->assertDatabaseCount('businesses', 1);
        $this->assertDatabaseCount('roles', 4);
        $this->assertSame($phones, User::query()->orderBy('id')->pluck('phone')->all());
        $this->assertDatabaseCount('catalogue_categories', 7);
        $this->assertSame($this->expectedCatalogueRows(), CatalogueItem::query()->withoutGlobalScopes()->count());
        $this->assertDatabaseCount('customers', DemoSeeder::CUSTOMER_COUNT);
        $this->assertDatabaseCount('service_orders', 5);
        $this->assertDatabaseCount('executions', 4);
    }

    public function test_today_has_visits_in_every_state(): void
    {
        $this->artisan('app:demo')->assertSuccessful();

        $statuses = Execution::query()->withoutGlobalScopes()->pluck('status')->map->value->countBy()->all();
        $this->assertEquals(['confirmed' => 3, 'disputed' => 1], $statuses);
        $this->assertSame(1, OrderItem::query()->withoutGlobalScopes()->where('status', 'pending_approval')->count());
        $waiting = OrderItem::query()->withoutGlobalScopes()->where('type', 'service')->where('status', 'requested')
            ->whereNotIn('id', Execution::query()->withoutGlobalScopes()->select('order_item_id'))
            ->pluck('name_snapshot')->all();
        $this->assertSame(['Classic pedicure', 'Cornrows (all back)'], $waiting);

        $braids = Execution::query()->withoutGlobalScopes()->with('contributors')->orderBy('id')->firstOrFail();
        $this->assertSame([6000, 2000, 2000], $braids->contributors->pluck('share_bp')->all());
        $this->assertTrue(InAppNotification::query()->withoutGlobalScopes()->where('type', 'additional.pending')->exists());
    }

    public function test_loads_the_price_list_with_variants_products_and_credit_splits(): void
    {
        $this->artisan('app:demo')->assertSuccessful();
        $business = Business::query()->sole();

        app(CurrentBusiness::class)->within($business->id, function (): void {
            $knotless = CatalogueItem::query()->where('name', 'Knotless braids')->with('variants')->sole();
            $this->assertTrue($knotless->has_variants);
            $this->assertNull($knotless->price_kobo);
            $this->assertSame(['Small' => 5_500_000, 'Medium' => 4_000_000, 'Large' => 3_000_000], $knotless->variants->pluck('price_kobo', 'name')->all());
            $this->assertTrue($knotless->variants->every(fn (CatalogueItem $variant) => $variant->primary_share_bp === 6000 && $variant->allocation_method === SplitMethod::PrimaryAssistant));

            $nailArt = CatalogueItem::query()->where('name', 'Nail art (per set)')->sole();
            $this->assertTrue($nailArt->quantity_allowed);
            $this->assertSame(SplitMethod::Equal, $nailArt->allocation_method);

            $hair = CatalogueItem::query()->where('name', 'X-pression braiding hair (pack)')->sole();
            $this->assertSame(ItemType::Product, $hair->type);
            $this->assertSame(350_000, $hair->price_kobo);
            $this->assertNull($hair->allocation_method);
        });
    }

    public function test_some_demo_customers_share_a_number_and_none_uses_a_staff_number(): void
    {
        $this->artisan('app:demo')->assertSuccessful();

        $shared = Customer::query()->withoutGlobalScopes()->whereNotNull('phone_e164')
            ->selectRaw('phone_e164, count(*) as total')->groupBy('phone_e164')->havingRaw('count(*) > 1')->get();
        $this->assertGreaterThanOrEqual(3, $shared->count());
        $this->assertGreaterThan(0, Customer::query()->withoutGlobalScopes()->whereNull('phone_e164')->count());
        $this->assertSame(0, Customer::query()->withoutGlobalScopes()->whereIn('phone_e164', User::query()->pluck('phone'))->count());
        $this->assertSame(0, Customer::query()->withoutGlobalScopes()->where('phone_e164', 'not like', '+234%000____')->count());
    }

    private function expectedCatalogueRows(): int
    {
        $rows = 0;

        foreach (DemoData::catalogue() as $categories) {
            foreach ($categories as $items) {
                foreach ($items as $item) {
                    $rows += 1 + count($item['variants'] ?? []);
                }
            }
        }

        return $rows;
    }

    public function test_demo_staff_can_sign_in_with_email_or_phone(): void
    {
        $this->artisan('app:demo')->assertSuccessful();
        $kemi = User::query()->where('email', 'kemi@adunni.test')->sole();
        $headers = ['Origin' => 'http://localhost:3000'];

        $this->postJson('api/v1/auth/login', ['identifier' => 'kemi@adunni.test', 'password' => 'Adunni@2026'], $headers)->assertOk();
        $this->postJson('api/v1/auth/logout', [], $headers)->assertOk();
        $this->postJson('api/v1/auth/login', ['identifier' => (string) $kemi->phone, 'password' => 'Adunni@2026'], $headers)
            ->assertOk()
            ->assertJsonPath('data.home', 'desk');
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('app:demo')
            ->expectsOutput('Demo data cannot be loaded in production.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_fresh_rebuild_stops_when_not_confirmed(): void
    {
        $this->artisan('app:demo', ['--fresh' => true])
            ->expectsConfirmation('This deletes ALL data in the "bizzmag_testing" database. Continue?', 'no')
            ->expectsOutput('Nothing changed.')
            ->assertFailed();
    }

    public function test_the_history_bills_past_days_through_the_real_rules_once(): void
    {
        config(['demo.history_days' => 3]);

        $this->artisan('app:demo')->assertSuccessful();
        $invoices = Invoice::query()->withoutGlobalScopes()->count();
        $this->artisan('app:demo')->assertSuccessful();

        $this->assertGreaterThan(10, $invoices);
        $this->assertSame($invoices, Invoice::query()->withoutGlobalScopes()->count(), 'Running again adds no history.');
        $this->assertSame(0, (int) InvoiceRevision::query()->withoutGlobalScopes()->sum('tax_kobo'), 'Tax ships switched off.');
        $this->assertSame(
            (int) InvoiceLine::query()->where('type', 'service')->whereIn('order_item_id', Execution::query()->withoutGlobalScopes()->whereNotNull('active_item_key')->select('order_item_id'))->sum('net_kobo'),
            (int) LedgerEntry::query()->withoutGlobalScopes()->whereNull('superseded_at')->sum('allocated_kobo'),
        );
        $this->assertSame(0, ServiceOrder::query()->withoutGlobalScopes()->where('opened_business_day', '<', now('Africa/Lagos')->toDateString())->where('status', 'open')->count(), 'Past visits are billed or cancelled.');
    }

    public function test_the_history_is_paid_through_the_real_rules(): void
    {
        config(['demo.history_days' => 4]);

        $this->artisan('app:demo')->assertSuccessful();

        $this->assertGreaterThan(30, Payment::query()->withoutGlobalScopes()->count());
        $this->assertSame(Payment::query()->withoutGlobalScopes()->count(), Receipt::query()->withoutGlobalScopes()->count());
        $this->assertSame(['cash', 'pos', 'transfer'], Payment::query()->withoutGlobalScopes()->distinct()->orderBy('method')->pluck('method')->map(fn ($method) => $method->value)->all());

        $waiting = Payment::query()->withoutGlobalScopes()->where('method', 'transfer')->whereNotIn('id', DB::table('transfer_verifications')->select('payment_id'))->count();
        $this->assertLessThanOrEqual(3, $waiting, 'Only a few recent transfers are left waiting.');

        app(CurrentBusiness::class)->within(Business::query()->sole()->id, function (): void {
            foreach (ServiceOrder::query()->where('status', 'finalised')->get() as $order) {
                $balance = app(Balances::class)->of($order);
                $this->assertLessThanOrEqual($balance->totalKobo, $balance->netPaidKobo);
            }
        });
    }

    public function test_a_history_from_before_payments_gets_its_payments_once(): void
    {
        config(['demo.history_days' => 2]);
        $this->artisan('app:demo')->assertSuccessful();
        // A P4 database had no payments and no end-of-day closings (P6).
        DB::table('closing_events')->delete();
        DB::table('cashier_closing_lines')->delete();
        DB::table('cashier_closings')->delete();
        DB::table('receipts')->delete();
        DB::table('transfer_verifications')->delete();
        DB::table('payment_reversals')->delete();
        DB::table('invoice_revisions')->whereNotNull('refund_id')->update(['refund_id' => null]);
        DB::table('refunds')->delete();
        DB::table('payments')->delete();

        $this->artisan('app:demo')->assertSuccessful();
        $paid = Payment::query()->withoutGlobalScopes()->count();
        $this->artisan('app:demo')->assertSuccessful();

        $this->assertGreaterThan(10, $paid);
        $this->assertSame($paid, Payment::query()->withoutGlobalScopes()->count());
    }

    public function test_the_history_has_its_end_of_day_closings_with_a_shortage_and_a_returned_day(): void
    {
        config(['demo.history_days' => 10]);

        $this->artisan('app:demo')->assertSuccessful();

        $closings = DB::table('cashier_closings')->get();
        $this->assertGreaterThan(5, $closings->where('status', 'approved')->count());
        $this->assertSame(0, $closings->where('status', 'draft')->where('business_day', '<', now('Africa/Lagos')->toDateString())->count());
        $yesterday = now('Africa/Lagos')->subDay()->toDateString();
        $this->assertTrue($closings->where('business_day', $yesterday)->every(fn ($closing) => $closing->status === 'submitted'));
        $this->assertSame(1, DB::table('cashier_closing_lines')->where('method', 'cash')->where('discrepancy_kobo', -200_000)->count());
        $this->assertGreaterThan(0, $closings->where('submission_no', 2)->count());
    }

    public function test_the_history_has_bonus_rules_an_approved_month_a_month_to_approve_and_a_carried_correction(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 07:00', 'Africa/Lagos'));
        config(['demo.history_days' => 45]);

        $this->artisan('app:demo')->assertSuccessful();

        $rules = DB::table('bonus_rules')->orderBy('id')->get();
        $this->assertSame([DemoBonuses::FIVE_PERCENT, DemoBonuses::BUSY_MONTH, DemoBonuses::TIERED], $rules->pluck('name')->all());
        $this->assertSame([1, 1, 0], $rules->pluck('is_active')->map(fn ($active) => (int) $active)->all());

        $lines = DB::table('bonus_calculations')->where('bonus_rule_id', $rules[0]->id)->where('status', '!=', 'voided')->get();
        $this->assertTrue($lines->where('period_start', '2026-10-01')->isNotEmpty());
        $this->assertTrue($lines->where('period_start', '2026-10-01')->every(fn ($line) => $line->status === 'approved'));
        $this->assertTrue($lines->where('period_start', '2026-11-01')->every(fn ($line) => $line->status === 'calculated'));
        $this->assertSame(0, $lines->where('period_start', '2026-09-01')->count(), 'September has no billed work in a 45-day history.');

        $corrections = DB::table('bonus_adjustments')->where('kind', 'correction')->get();
        $this->assertSame(2, $corrections->count(), 'One shared October service moved to 60/40: one person gains, the other loses.');
        $this->assertSame(0, (int) $corrections->sum('amount_kobo'));
        $this->assertTrue($corrections->every(fn ($adjustment) => $adjustment->origin_period_start === '2026-10-01' && $adjustment->linked_calculation_id !== null));

        $this->artisan('app:demo')->assertSuccessful();
        $this->assertSame(3, DB::table('bonus_rules')->count());
    }

    public function test_the_vat_option_bills_the_history_with_vat(): void
    {
        config(['demo.history_days' => 1]);

        $this->artisan('app:demo', ['--vat' => true])->expectsOutputToContain('with VAT at 7.5%')->assertSuccessful();

        $this->assertDatabaseHas('tax_settings', ['enabled' => true, 'rate_bp' => 750, 'mode' => 'exclusive']);
        $this->assertGreaterThan(0, (int) InvoiceRevision::query()->withoutGlobalScopes()->sum('tax_kobo'));
    }
}
