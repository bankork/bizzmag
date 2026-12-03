<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Business\Models\BusinessSetting;
use App\Domain\Business\Models\TaxSetting;
use App\Domain\Catalogue\Models\CatalogueCategory;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Customers\Models\Customer;
use App\Domain\Documents\Models\SharedDocumentLink;
use App\Domain\Execution\Models\Execution;
use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Notifications\Models\InAppNotification;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Exceptions\BusinessScopeMissing;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsClosings;
use Tests\Support\BuildsPayments;

/**
 * FR-IAM-007 and SEC-003: with two salons in one database, nobody in one
 * can see or change anything in the other, by list or by ID.
 */
class BusinessIsolationTest extends ApiTestCase
{
    use BuildsClosings, BuildsPayments;

    public function test_the_staff_list_shows_only_this_salon(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $this->staffMember($ivie['business'], SystemRole::Employee, ['name' => 'Osaro Ighodaro']);

        $names = array_column($this->signIn($adunni['owner'])->getJson('api/v1/users')->assertOk()->json('data'), 'name');

        $this->assertSame(['Salon Owner'], $names);
    }

    public function test_a_user_from_another_salon_is_not_found_by_id(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $osaro = $this->staffMember($ivie['business'], SystemRole::Employee);
        $this->signIn($adunni['owner']);

        $this->getJson("api/v1/users/{$osaro->id}")->assertNotFound();
        $this->patchJson("api/v1/users/{$osaro->id}", ['name' => 'Taken over'])->assertNotFound();
        $this->postJson("api/v1/users/{$osaro->id}/disable")->assertNotFound();
        $this->postJson("api/v1/users/{$osaro->id}/reset-password", ['password' => 'Temp-pass-2026'])->assertNotFound();

        $this->assertTrue($osaro->refresh()->is_active);
        $this->assertNotSame('Taken over', $osaro->name);
    }

    public function test_roles_from_another_salon_cannot_be_seen_edited_or_assigned(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $theirCashier = $this->systemRole($ivie['business'], SystemRole::Cashier);
        $employee = $this->staffMember($adunni['business'], SystemRole::Employee);
        $this->signIn($adunni['owner']);

        $roleIds = array_column($this->getJson('api/v1/roles')->json('data'), 'id');
        $this->assertNotContains($theirCashier->id, $roleIds);
        $this->assertCount(4, $roleIds);

        $this->patchJson("api/v1/roles/{$theirCashier->id}", ['discount_cap_bp' => 10000])->assertNotFound();
        $this->putJson("api/v1/users/{$employee->id}/roles", ['role_ids' => [$theirCashier->id]])->assertStatus(422);
        $this->assertSame(1000, $theirCashier->refresh()->discount_cap_bp);
    }

    public function test_settings_tax_and_history_belong_to_each_salon(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');

        $this->signIn($ivie['owner'])->patchJson('api/v1/settings/tax', ['version' => 1, 'enabled' => true, 'name' => 'VAT', 'rate_bp' => 750, 'mode' => 'exclusive'])->assertOk();
        $this->patchJson('api/v1/settings', ['version' => 1, 'windows' => ['late_submission_hours' => 12]])->assertOk();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->signIn($adunni['owner']);

        $this->getJson('api/v1/settings/tax')->assertJsonPath('data.enabled', false);
        $this->getJson('api/v1/settings')->assertJsonPath('data.profile.name', 'Adunni Hair & Beauty Studio')->assertJsonPath('data.windows.late_submission_hours.value', 48);
        $this->assertSame(['business.installed'], array_column($this->getJson('api/v1/settings/history')->json('data'), 'action'));
    }

    public function test_catalogue_items_and_categories_belong_to_each_salon(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $theirs = app(CurrentBusiness::class)->within($ivie['business']->id, function (): CatalogueItem {
            $category = CatalogueCategory::factory()->create(['name' => 'Braids']);

            return CatalogueItem::factory()->create(['category_id' => $category->id, 'name' => 'Ivie knotless', 'price_kobo' => 3_000_000]);
        });
        $this->signIn($adunni['owner']);

        $this->assertSame([], $this->getJson('api/v1/catalogue/items')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/catalogue/categories')->json('data'));
        $this->getJson("api/v1/catalogue/items/{$theirs->id}")->assertNotFound();
        $this->getJson("api/v1/catalogue/items/{$theirs->id}/history")->assertNotFound();
        $this->patchJson("api/v1/catalogue/items/{$theirs->id}", ['version' => 1, 'price_kobo' => 1])->assertNotFound();
        $this->postJson("api/v1/catalogue/items/{$theirs->id}/deactivate")->assertNotFound();
        $this->patchJson("api/v1/catalogue/categories/{$theirs->category_id}", ['version' => 1, 'name' => 'Taken'])->assertNotFound();
        $this->postJson('api/v1/catalogue/items', ['category_id' => $theirs->category_id, 'name' => 'Sneaky', 'price_kobo' => 1, 'allocation_method' => 'equal'])->assertStatus(422);
        $this->postJson('api/v1/catalogue/items', ['parent_id' => $theirs->id, 'name' => 'Sneaky', 'price_kobo' => 1])->assertStatus(422);
        $this->postJson('api/v1/catalogue/categories/reorder', ['type' => 'service', 'ids' => [$theirs->category_id]])->assertStatus(422);

        $this->assertSame(3_000_000, CatalogueItem::query()->withoutGlobalScopes()->findOrFail($theirs->id)->price_kobo);
        $this->assertSame(1, CatalogueItem::query()->withoutGlobalScopes()->count());
    }

    public function test_customers_belong_to_each_salon_and_their_numbers_do_not_trigger_the_warning(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $theirs = app(CurrentBusiness::class)->within($ivie['business']->id, fn () => Customer::factory()->create(['name' => 'Osas Ehigie', 'phone_e164' => '+2348030001234']));
        $this->signIn($adunni['owner']);

        $this->assertSame([], $this->getJson('api/v1/customers?filter[q]=Osas')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/customers?filter[q]=08030001234')->json('data'));
        $this->getJson("api/v1/customers/{$theirs->id}")->assertNotFound();
        $this->patchJson("api/v1/customers/{$theirs->id}", ['version' => 1, 'name' => 'Taken'])->assertNotFound();
        $this->postJson("api/v1/customers/{$theirs->id}/anonymise", ['confirm' => 'REMOVE'])->assertNotFound();
        $this->postJson('api/v1/customers', ['name' => 'Funke Adeyemi', 'phone' => '08030001234'])->assertCreated();

        $this->assertSame('Osas Ehigie', Customer::query()->withoutGlobalScopes()->findOrFail($theirs->id)->name);
    }

    public function test_visits_items_and_records_of_another_salon_cannot_be_seen_or_changed(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $iviesStylist = $this->staffMember($ivie['business'], SystemRole::Employee);
        $theirService = $this->service($ivie['business'], 'Ivie knotless', 3_000_000);
        $theirOrder = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $theirService->id]]);
        $theirItem = $this->firstItem($theirOrder);
        $theirWork = $this->record($iviesStylist, $theirItem);
        $ours = $this->service($adunni['business'], 'Cornrows', 800_000);
        $this->signIn($adunni['owner']);

        $this->assertSame([], $this->getJson('api/v1/orders?filter[status]=all')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/approvals')->json('data'));
        $this->getJson("api/v1/orders/{$theirOrder->id}")->assertNotFound();
        $this->postJson("api/v1/orders/{$theirOrder->id}/items", ['catalogue_item_id' => $ours->id])->assertNotFound();
        $this->postJson("api/v1/orders/{$theirOrder->id}/cancel", ['reason' => 'Taken over'])->assertNotFound();
        $this->postJson("api/v1/order-items/{$theirItem->id}/cancel", ['reason' => 'Taken over'])->assertNotFound();
        $this->postJson("api/v1/order-items/{$theirItem->id}/price-override", ['price_kobo' => 1, 'reason' => 'Taken over'])->assertNotFound();
        $this->withHeader('Idempotency-Key', 'isolation-0001')->postJson("api/v1/order-items/{$theirItem->id}/executions", ['primary_employee_id' => $this->profileOf($iviesStylist)->id])->assertNotFound();
        $this->postJson("api/v1/executions/{$theirWork->id}/cancel", ['reason' => 'Taken over'])->assertNotFound();
        $this->postJson("api/v1/executions/{$theirWork->id}/dispute", ['reason' => 'Taken over'])->assertNotFound();

        $this->postJson('api/v1/orders', ['items' => [['catalogue_item_id' => $theirService->id]]])->assertStatus(422)->assertJsonPath('code', 'ITEM_NOT_ACTIVE');
        $this->postJson('api/v1/orders', ['items' => [['catalogue_item_id' => $ours->id, 'employee_ids' => [$this->profileOf($iviesStylist)->id]]]])
            ->assertStatus(422)->assertJsonPath('code', 'STAFF_NOT_ELIGIBLE');
        $this->assertSame([], array_column($this->getJson('api/v1/staff-directory')->json('data'), 'name'));

        $this->assertSame('open', ServiceOrder::query()->withoutGlobalScopes()->findOrFail($theirOrder->id)->status->value);
        $this->assertSame('confirmed', Execution::query()->withoutGlobalScopes()->findOrFail($theirWork->id)->status->value);
    }

    public function test_notifications_belong_to_their_person_and_salon(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $stylist = $this->staffMember($ivie['business'], SystemRole::Employee);
        $order = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $this->service($ivie['business'], 'Ivie knotless', 3_000_000)->id, 'employee_ids' => [$this->profileOf($stylist)->id]]]);

        $this->assertSame(1, InAppNotification::query()->withoutGlobalScopes()->where('business_id', $ivie['business']->id)->count());
        $this->signIn($adunni['owner']);
        $this->assertSame([], $this->getJson('api/v1/notifications')->json('data'));
        $this->postJson('api/v1/notifications/read', ['all' => true])->assertJsonPath('data.marked', 0);
        $this->assertNotNull($order->id);
    }

    public function test_bills_invoices_discounts_and_exceptions_of_another_salon_cannot_be_seen_or_changed(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $iviesStylist = $this->staffMember($ivie['business'], SystemRole::Employee);
        $iviesCashier = $this->staffMember($ivie['business'], SystemRole::Cashier, withProfile: false);
        $service = $this->service($ivie['business'], 'Ivie knotless', 3_000_000);
        $billed = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $service->id]]);
        $this->record($iviesStylist, $this->firstItem($billed));
        $invoice = $this->finalise($ivie['owner'], $billed, 'Checked by hand');
        $open = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $service->id]]);
        $discount = $this->discount($iviesCashier, $open, null, DiscountKind::Percent, 2500);
        $request = ApprovalRequest::query()->withoutGlobalScopes()->sole();
        $this->signIn($adunni['owner']);

        $this->assertSame([], $this->getJson('api/v1/invoices')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/approvals')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/exceptions')->json('data'));
        $this->getJson("api/v1/invoices/{$invoice->id}")->assertNotFound();
        $this->get("api/v1/invoices/{$invoice->id}/pdf")->assertNotFound();
        $this->getJson("api/v1/orders/{$open->id}/invoice-preview")->assertNotFound();
        $this->getJson("api/v1/orders/{$open->id}/reconciliation")->assertNotFound();
        $this->postJson("api/v1/orders/{$open->id}/discounts", ['kind' => 'percent', 'value' => 100, 'reason' => 'Taken over'])->assertNotFound();
        $this->postJson("api/v1/discounts/{$discount->id}/remove", ['reason' => 'Taken over'])->assertNotFound();
        $this->postJson("api/v1/approvals/{$request->id}/approve")->assertNotFound();
        $this->withHeader('Idempotency-Key', 'isolation-0002')->postJson("api/v1/orders/{$open->id}/finalise", ['displayed_total_kobo' => 3_000_000])->assertNotFound();

        $this->assertSame(1, Invoice::query()->withoutGlobalScopes()->count());
        $this->assertSame('pending', $request->refresh()->status->value);
    }

    public function test_payments_receipts_links_and_history_of_another_salon_cannot_be_seen_or_changed(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $iviesStylist = $this->staffMember($ivie['business'], SystemRole::Employee);
        $iviesCashier = $this->staffMember($ivie['business'], SystemRole::Cashier, withProfile: false);
        $order = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $this->service($ivie['business'], 'Ivie knotless', 3_000_000)->id]]);
        $this->record($iviesStylist, $this->firstItem($order));
        $invoice = $this->finalise($ivie['owner'], $order);
        $payment = $this->pay($iviesCashier, $order, 1_000_000, PaymentMethod::Transfer);
        $this->signIn($adunni['owner']);
        $key = fn () => $this->withHeader('Idempotency-Key', $this->idempotencyKey());

        $this->assertSame([], $this->getJson('api/v1/transfers')->json('data'));
        $this->getJson("api/v1/orders/{$order->id}/payments")->assertNotFound();
        $this->getJson("api/v1/orders/{$order->id}/timeline")->assertNotFound();
        $this->getJson("api/v1/receipts/{$payment->receipt->id}")->assertNotFound();
        $this->get("api/v1/receipts/{$payment->receipt->id}/pdf")->assertNotFound();
        $key()->postJson("api/v1/orders/{$order->id}/payments", ['method' => 'cash', 'amount_kobo' => 100])->assertNotFound();
        $key()->postJson("api/v1/payments/{$payment->id}/reverse", ['reason' => 'Taken over'])->assertNotFound();
        $key()->postJson("api/v1/payments/{$payment->id}/reject-transfer", ['reason' => 'Taken over'])->assertNotFound();
        $key()->postJson("api/v1/orders/{$order->id}/refunds", ['amount_kobo' => 100, 'method' => 'cash', 'reason' => 'Taken over'])->assertNotFound();
        $key()->postJson("api/v1/orders/{$order->id}/amendments", ['reason' => 'Taken over', 'remove' => [1], 'displayed_total_kobo' => 0])->assertNotFound();
        $key()->postJson("api/v1/invoices/{$invoice->id}/void", ['reason' => 'Taken over'])->assertNotFound();
        $this->postJson('api/v1/documents/share-links', ['document_type' => 'invoice', 'document_id' => $invoice->id])->assertNotFound();
        $this->postJson('api/v1/documents/email', ['document_type' => 'receipt', 'document_id' => $payment->receipt->id, 'email' => 'x@example.com'])->assertNotFound();

        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, SharedDocumentLink::query()->withoutGlobalScopes()->count());
        $this->assertSame(1_000_000, $this->netPaid($order));
    }

    public function test_closings_figures_reports_and_imports_of_another_salon_cannot_be_seen_or_changed(): void
    {
        Storage::fake('local');
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $iviesStylist = $this->staffMember($ivie['business'], SystemRole::Employee);
        $iviesCashier = $this->staffMember($ivie['business'], SystemRole::Cashier, withProfile: false);
        $order = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $this->service($ivie['business'], 'Ivie knotless', 3_000_000)->id]]);
        $this->record($iviesStylist, $this->firstItem($order));
        $this->finalise($ivie['owner'], $order);
        $this->pay($iviesCashier, $order, 3_000_000, PaymentMethod::Cash);
        $closing = $this->closingOf($iviesCashier);
        $import = $this->as($ivie['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => UploadedFile::fake()->createWithContent('customers.csv', "name,phone,email,notes\nOsas Igbinedion,0803 555 0101,,\n")], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');

        $this->as($adunni['owner']);
        $key = fn () => $this->withHeader('Idempotency-Key', $this->idempotencyKey());

        $this->assertSame([], $this->getJson('api/v1/closings')->json('data'));
        $this->getJson("api/v1/closings/{$closing->id}")->assertNotFound();
        $this->patchJson("api/v1/closings/{$closing->id}", ['version' => $closing->version, 'declared_cash_kobo' => 0])->assertNotFound();
        foreach (['submit', 'approve', 'return', 'reopen'] as $action) {
            $key()->postJson("api/v1/closings/{$closing->id}/{$action}", ['reason' => 'Taken over', 'version' => $closing->version])->assertNotFound();
        }
        $this->getJson('api/v1/closings/pos-total')->assertOk()->assertJsonPath('data.expected_kobo', 0);
        $this->getJson('api/v1/dashboard')->assertOk()->assertJsonPath('data.figures.billed_kobo', 0)->assertJsonPath('data.figures.collected_kobo', 0);
        $this->getJson('api/v1/reports/payments')->assertOk()->assertJsonPath('data.totals.collected_kobo', 0);
        $this->assertSame([], $this->getJson('api/v1/imports')->json('data'));
        $this->getJson("api/v1/imports/{$import}")->assertNotFound();
        $this->getJson("api/v1/imports/{$import}/rows")->assertNotFound();
        $this->postJson("api/v1/imports/{$import}/commit")->assertNotFound();
        $this->postJson("api/v1/imports/{$import}/discard")->assertNotFound();

        $this->assertSame('draft', $closing->refresh()->status->value);
        $this->assertSame('checked', ImportBatch::query()->withoutGlobalScopes()->findOrFail($import)->status->value);
        $this->assertSame(0, Customer::query()->withoutGlobalScopes()->count());
    }

    public function test_staff_figures_bonus_rules_and_bonuses_of_another_salon_cannot_be_seen_or_changed(): void
    {
        $adunni = $this->installSalon('Adunni Hair & Beauty Studio', 'owner@adunni.test');
        $ivie = $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $iviesStylist = $this->staffMember($ivie['business'], SystemRole::Employee);
        $this->travelTo(CarbonImmutable::parse('2026-06-10 10:00', 'Africa/Lagos'));
        $order = $this->openVisit($ivie['business'], $ivie['owner'], [['catalogue_item_id' => $this->service($ivie['business'], 'Ivie knotless', 3_000_000)->id]]);
        $this->record($iviesStylist, $this->firstItem($order));
        $this->finalise($ivie['owner'], $order);
        $this->travelTo(CarbonImmutable::parse('2026-07-02 10:00', 'Africa/Lagos'));
        $rule = $this->as($ivie['owner'])->postJson('api/v1/bonus-rules', ['name' => 'Ivie 5%', 'definition' => ['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]]])->json('data.id');
        $run = $this->as($ivie['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())->postJson("api/v1/bonus-rules/{$rule}/calculate", ['period_start' => '2026-06-01'])->assertCreated()->json('data');
        $line = $run['lines'][0]['id'];
        $stylist = EmployeeProfile::query()->withoutGlobalScopes()->where('user_id', $iviesStylist->id)->value('id');

        $this->as($adunni['owner']);
        $key = fn () => $this->withHeader('Idempotency-Key', $this->idempotencyKey());

        $this->getJson('api/v1/performance/team?from=2026-06-01&to=2026-06-30')->assertOk()->assertJsonPath('data.people', [])->assertJsonPath('data.totals.net_service_kobo', 0);
        $this->getJson("api/v1/performance/team/{$stylist}")->assertNotFound();
        $this->assertSame([], $this->getJson('api/v1/bonus-rules')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/bonus-runs')->json('data'));
        $this->assertSame([], $this->getJson('api/v1/bonus-adjustments')->json('data'));
        $this->getJson("api/v1/bonus-rules/{$rule}")->assertNotFound();
        $this->patchJson("api/v1/bonus-rules/{$rule}", ['name' => 'Taken', 'definition' => ['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 100]]])->assertNotFound();
        $this->postJson("api/v1/bonus-rules/{$rule}/deactivate")->assertNotFound();
        $key()->postJson("api/v1/bonus-rules/{$rule}/calculate", ['period_start' => '2026-06-01'])->assertNotFound();
        $this->getJson("api/v1/bonus-runs/{$run['id']}")->assertNotFound();
        $key()->postJson("api/v1/bonus-runs/{$run['id']}/approve")->assertNotFound();
        $this->getJson("api/v1/bonus-calculations/{$line}")->assertNotFound();
        foreach (['approve', 'void', 'pay'] as $action) {
            $key()->postJson("api/v1/bonus-calculations/{$line}/{$action}", ['reason' => 'Taken over', 'paid_on' => '2026-07-01', 'method' => 'cash'])->assertNotFound();
        }
        $this->getJson('api/v1/dashboard?period=month')->assertOk()->assertJsonPath('data.bonuses.calculated.count', 0);

        $this->assertSame('calculated', DB::table('bonus_calculations')->where('id', $line)->value('status'));
    }

    public function test_business_owned_models_return_nothing_without_a_current_business(): void
    {
        $adunni = $this->installSalon();
        app(CurrentBusiness::class)->set(null);

        $this->assertSame(0, TaxSetting::query()->count());
        $this->assertSame(0, BusinessSetting::query()->count());
        $this->assertSame(1, app(CurrentBusiness::class)->within($adunni['business']->id, fn () => TaxSetting::query()->count()));
    }

    public function test_creating_business_owned_data_without_a_current_business_is_refused(): void
    {
        $this->expectException(BusinessScopeMissing::class);

        EmployeeProfile::factory()->create();
    }
}
