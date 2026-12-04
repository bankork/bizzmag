<?php

namespace Tests\Feature\Api\V1\Customers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * FR-CUS-008 and 010: the customer list carries visits, spend and balance,
 * splits into segments and sorts on them, and the customer page shows
 * bills, payments, favourite services and who serves them.
 */
class CustomerFiguresTest extends ApiTestCase
{
    use BuildsClosings;

    /**
     * @param  array<string, mixed>  $salon
     */
    private function customer(array $salon, string $name): Customer
    {
        return app(CurrentBusiness::class)->within($salon['business']->id, fn () => Customer::factory()->create(['name' => $name]));
    }

    /**
     * @param  array<string, mixed>  $salon
     */
    private function billedFor(array $salon, Customer $customer): ServiceOrder
    {
        $order = $this->billedVisit($salon);
        ServiceOrder::query()->withoutGlobalScopes()->whereKey($order->id)->update(['customer_id' => $customer->id, 'guest_name' => null]);

        return $order->refresh();
    }

    public function test_the_list_has_figures_segments_counts_and_sorts(): void
    {
        $salon = $this->salonWithStaff();
        $funke = $this->customer($salon, 'Funke Adebayo');
        $amaka = $this->customer($salon, 'Amaka Obi');
        $this->customer($salon, 'Bisi Alabi');
        $ronke = $this->customer($salon, 'Ronke Bello');
        $gone = $this->customer($salon, 'Removed Person');

        $paid = $this->billedFor($salon, $funke);
        $part = $this->billedFor($salon, $funke);
        $this->pay($salon['cashier'], $paid, 3_000_000, PaymentMethod::Pos);
        $this->pay($salon['cashier'], $part, 1_000_000);
        $this->pay($salon['cashier'], $this->billedFor($salon, $amaka), 3_000_000);

        for ($visit = 0; $visit < 6; $visit++) {
            $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Wash '.$visit, 500_000)->id]], ['customer_id' => $ronke->id]);
        }

        $this->as($salon['owner'])->postJson("api/v1/customers/{$gone->id}/anonymise", ['confirm' => 'REMOVE'])->assertOk();

        $list = $this->as($salon['cashier'])->getJson('api/v1/customers?sort=balance')->assertOk();
        $list->assertJsonPath('data.0.name', 'Funke Adebayo')
            ->assertJsonPath('data.0.visits', 2)
            ->assertJsonPath('data.0.spent_kobo', 6_000_000)
            ->assertJsonPath('data.0.owes_kobo', 2_000_000)
            ->assertJsonPath('meta.counts', ['all' => 4, 'regular' => 1, 'new' => 2, 'owing' => 1, 'removed' => 1])
            ->assertJsonPath('meta.summary.owed_kobo', 2_000_000)
            ->assertJsonPath('meta.summary.owing', 1)
            ->assertJsonPath('meta.summary.regulars', 1)
            ->assertJsonPath('meta.summary.customers', 4);

        $this->as($salon['cashier'])->getJson('api/v1/customers?filter[segment]=regular')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ronke Bello')->assertJsonPath('data.0.visits', 6);
        $this->as($salon['cashier'])->getJson('api/v1/customers?filter[segment]=new&sort=name')->assertOk()
            ->assertJsonPath('data.*.name', ['Amaka Obi', 'Bisi Alabi']);
        $this->as($salon['cashier'])->getJson('api/v1/customers?filter[segment]=removed')->assertOk()->assertJsonCount(1, 'data');
        $this->as($salon['cashier'])->getJson('api/v1/customers?sort=spent')->assertOk()
            ->assertJsonPath('data.*.name', ['Funke Adebayo', 'Amaka Obi', 'Bisi Alabi', 'Ronke Bello']);
        $this->as($salon['cashier'])->getJson('api/v1/customers?sort=visits')->assertOk()->assertJsonPath('data.0.name', 'Ronke Bello');
        $this->as($salon['cashier'])->getJson('api/v1/customers?sort=recent')->assertOk()->assertJsonPath('data.3.name', 'Bisi Alabi');
        $this->as($salon['cashier'])->getJson('api/v1/customers?filter[segment]=everyone')->assertStatus(422);
    }

    public function test_the_profile_shows_bills_payments_favourites_and_who_serves_them(): void
    {
        $salon = $this->salonWithStaff();
        $funke = $this->customer($salon, 'Funke Adebayo');
        $paid = $this->billedFor($salon, $funke);
        $part = $this->billedFor($salon, $funke);
        $this->pay($salon['cashier'], $paid, 3_000_000, PaymentMethod::Pos);
        $this->pay($salon['cashier'], $part, 1_000_000);

        $profile = $this->as($salon['supervisor'])->getJson("api/v1/customers/{$funke->id}/profile")->assertOk();
        $profile->assertJsonPath('data.customer.name', 'Funke Adebayo')
            ->assertJsonPath('data.figures.visits', 2)
            ->assertJsonPath('data.figures.spent_kobo', 6_000_000)
            ->assertJsonPath('data.figures.average_bill_kobo', 3_000_000)
            ->assertJsonPath('data.figures.owes_kobo', 2_000_000)
            ->assertJsonPath('data.figures.owing_bills', 1)
            ->assertJsonPath('data.usually_books.0.count', 2)
            ->assertJsonPath('data.served_by.0.count', 2)
            ->assertJsonCount(2, 'data.bills')
            ->assertJsonPath('data.bills.0.status', 'partially_paid')
            ->assertJsonPath('data.bills.0.balance_kobo', 2_000_000)
            ->assertJsonPath('data.bills.1.status', 'paid')
            ->assertJsonCount(2, 'data.payments');
        $this->assertEqualsCanonicalizing(['Ada', 'Bisi'], array_column($profile->json('data.served_by'), 'name'));
        $this->as($salon['supervisor'])->getJson("api/v1/customers/{$funke->id}/orders")->assertOk()->assertJsonPath('data.0.done_by', ['Ada', 'Bisi']);

        $other = $this->installSalon('Other Salon', 'owner@other.test');
        $this->as($other['owner'])->getJson("api/v1/customers/{$funke->id}/profile")->assertNotFound();
    }
}
