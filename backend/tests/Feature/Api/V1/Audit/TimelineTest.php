<?php

namespace Tests\Feature\Api\V1\Audit;

use App\Domain\Payments\Models\PaymentMethod;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * A visit's history (FR-AUD-010, roadmap P5 acceptance: "the timeline shows
 * every step").
 */
class TimelineTest extends ApiTestCase
{
    use BuildsPayments;

    public function test_the_history_shows_every_step_in_order(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->thirtyThousandVisit($salon);
        $this->pay($salon['cashier'], $order, 1_000_000);
        $invoice = $this->finalise($salon['cashier'], $order);
        $this->pay($salon['cashier'], $order, 2_000_000, PaymentMethod::Pos, 'POS 004417');
        $this->as($salon['cashier'])->postJson('api/v1/documents/share-links', ['document_type' => 'invoice', 'document_id' => $invoice->id])->assertCreated();

        $events = $this->as($salon['supervisor'])->getJson("api/v1/orders/{$order->id}/timeline")->assertOk()->json('data');

        $this->assertSame([
            'Visit opened', 'Work recorded', 'Work recorded', 'Payment received', 'Bill finalised', 'Payment received', 'Share link made',
        ], array_column($events, 'label'));
        $this->assertSame('₦10,000.00 by cash, receipt RCT-'.now()->format('Y').'-00001 (part payment)', $events[3]['detail']);
        $this->assertSame($invoice->number.' for ₦30,000.00', $events[4]['detail']);
        $this->assertSame('Kemi Cashier', $events[5]['actor']);
        unset($braids);
    }

    public function test_staff_without_full_visit_access_cannot_read_it(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);

        $this->as($salon['ada'])->getJson("api/v1/orders/{$order->id}/timeline")->assertForbidden();
    }
}
