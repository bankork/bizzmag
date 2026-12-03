<?php

namespace Tests\Feature\Api\V1\System;

use App\Domain\Payments\Models\PaymentMethod;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBonuses;

/**
 * Finding work: unpaid bills at the desk, billed visits that still owe
 * money, and the counts behind the admin shortcuts and menu badges.
 */
class NavigationTest extends ApiTestCase
{
    use BuildsBonuses;

    /** @var array<string, mixed> */
    private array $salon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->salon = $this->salonWithStaff();
        $this->onDay('2026-11-20');
    }

    public function test_the_desk_lists_only_bills_with_money_owed_with_what_was_paid(): void
    {
        $unpaid = $this->billedService($this->salon, 1_000_000, [$this->salon['ada']], 'Unpaid braids');
        $part = $this->billedService($this->salon, 2_000_000, [$this->salon['ada']], 'Part paid braids');
        $paid = $this->billedService($this->salon, 3_000_000, [$this->salon['ada']], 'Paid braids');
        $this->pay($this->salon['cashier'], $part, 500_000, PaymentMethod::Cash);
        $this->pay($this->salon['cashier'], $paid, 3_000_000, PaymentMethod::Pos);

        $all = $this->as($this->salon['cashier'])->getJson('api/v1/invoices')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['unpaid', 'partially_paid', 'paid'], array_column($all, 'payment_status'));

        $owed = $this->getJson('api/v1/invoices?filter[payment]=owed')->assertOk()->assertJsonPath('meta.pagination.total', 2)->json('data');
        $this->assertEqualsCanonicalizing([$unpaid->id, $part->id], array_column(array_column($owed, 'order'), 'id'));
        $this->assertSame([1_500_000, 'partially_paid'], [collect($owed)->firstWhere('order.id', $part->id)['balance_kobo'], collect($owed)->firstWhere('order.id', $part->id)['payment_status']]);

        $visits = $this->getJson('api/v1/orders?filter[status]=owed')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$unpaid->id, $part->id], array_column($visits, 'id'));
    }

    public function test_the_work_queue_counts_only_what_the_person_may_open(): void
    {
        $this->billedService($this->salon, 1_000_000, [$this->salon['ada']]);

        $owner = $this->as($this->salon['owner'])->getJson('api/v1/work-queue')->assertOk()->json('data');
        $this->assertSame(1, $owner['unpaid_bills']);
        $this->assertSame(['approvals', 'bonuses_to_approve', 'bonuses_to_pay', 'closings_to_approve', 'review_queue', 'transfers_to_confirm', 'unpaid_bills'], collect($owner)->keys()->sort()->values()->all());

        $this->assertSame(['unpaid_bills'], array_keys($this->as($this->salon['cashier'])->getJson('api/v1/work-queue')->json('data')));
        $this->assertSame([], $this->as($this->salon['ada'])->getJson('api/v1/work-queue')->json('data'));
    }
}
