<?php

namespace Tests\Feature\Api\V1\Audit;

use App\Domain\Payments\Models\PaymentMethod;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * Audit search (FR-AUD-007, FR-AUD-008): by date, person, action, record and
 * visit reference, only within the salon, for audit.view (the owner).
 */
class AuditSearchTest extends ApiTestCase
{
    use BuildsClosings;

    public function test_the_owner_finds_one_persons_payments_on_one_visit(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->visitToPay($salon);
        $other = $this->visitToPay($salon);
        $this->pay($salon['cashier'], $order, 100_000);
        $this->pay($salon['cashier'], $order, 200_000, PaymentMethod::Pos);
        $this->pay($salon['supervisor'], $other, 300_000);

        $this->as($salon['owner'])->getJson('api/v1/audit?action=payment.&actor_id='.$salon['cashier']->id.'&order_reference='.$order->reference)->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.label', 'Payment received')
            ->assertJsonPath('data.items.0.detail', '₦2,000.00 by POS, receipt RCT-'.now()->format('Y').'-00002 (part payment)')
            ->assertJsonPath('data.items.0.actor', 'Kemi Cashier')
            ->assertJsonPath('data.has_more', false);

        $this->as($salon['owner'])->getJson('api/v1/audit?action=payment.recorded&from='.now()->addDay()->toDateString())->assertOk()->assertJsonCount(0, 'data.items');
        $this->as($salon['owner'])->getJson('api/v1/audit?order_reference=V-0000-99999')->assertOk()->assertJsonCount(0, 'data.items');
        $this->as($salon['owner'])->getJson('api/v1/audit/actions')->assertOk()->assertJsonFragment(['action' => 'closing.submitted', 'label' => 'End of day submitted']);
    }

    public function test_another_salons_records_never_appear_and_only_the_owner_searches(): void
    {
        $salon = $this->salonWithStaff();
        $elsewhere = $this->installSalon('Ivie Beauty Bar', 'ivie@salon.test');
        $this->pay($salon['cashier'], $this->visitToPay($salon), 100_000);

        $this->as($elsewhere['owner'])->getJson('api/v1/audit?action=payment.recorded')->assertOk()->assertJsonCount(0, 'data.items');
        $this->as($salon['supervisor'])->getJson('api/v1/audit')->assertForbidden();
        $this->as($salon['owner'])->getJson('api/v1/audit?action=DROP TABLE')->assertStatus(422);
    }
}
