<?php

namespace Tests\Feature\Api\V1\Billing;

use App\Domain\Billing\Models\ExceptionReview;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\InvoiceRevision;
use App\Domain\Billing\Models\ReconciliationDecision;
use App\Domain\Execution\Models\Execution;
use App\Domain\Execution\Models\ExecutionContributor;
use App\Domain\Execution\Models\ExecutionStatus;
use App\Domain\Execution\Models\JoinedVia;
use App\Domain\Notifications\Models\InAppNotification;
use App\Domain\Orders\Models\ItemStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Performance\Models\LedgerEntry;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBills;

/**
 * What can still happen once a visit is billed (FR-EXE-013, FR-ATTR-013,
 * FR-ADD-011, §14.12, §14.13), the R4 decision (FR-REC-003) and the
 * exceptions list (DR-011).
 */
class AfterTheBillTest extends ApiTestCase
{
    use BuildsBills;

    public function test_late_work_on_a_removed_service_is_accepted_shows_as_r7_and_leaves_the_invoice_alone(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids, $wash] = $this->braidsAndWash($salon);
        $this->as($salon['cashier'])->postJson("api/v1/order-items/{$wash->id}/cancel", ['reason' => 'No time'])->assertOk();
        $this->finalise($salon['cashier'], $order);
        $totalBefore = InvoiceRevision::query()->withoutGlobalScopes()->sole()->total_kobo;

        $this->as($salon['bisi'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/order-items/{$wash->id}/executions")->assertCreated()->assertJsonPath('data.late', true);

        $this->as($salon['owner'])->getJson("api/v1/orders/{$order->id}/reconciliation")->assertOk()
            ->assertJsonFragment(['code' => 'R7', 'order_item_id' => $wash->id, 'high_priority' => true]);
        $this->as($salon['owner'])->getJson('api/v1/exceptions')->assertOk()
            ->assertJsonPath('data.0.code', 'R7')->assertJsonPath('data.0.high_priority', true);
        $this->assertSame($totalBefore, InvoiceRevision::query()->withoutGlobalScopes()->sole()->total_kobo);
        $this->assertSame(1, InvoiceLine::query()->count());
        $this->assertSame(0, LedgerEntry::query()->withoutGlobalScopes()->where('execution_id', '!=', Execution::query()->withoutGlobalScopes()->where('order_item_id', $braids->id)->value('id'))->count());
        $this->assertSame(1, InAppNotification::query()->withoutGlobalScopes()->where('type', 'exception.r7')->where('user_id', $salon['owner']->id)->count());
    }

    public function test_the_late_window_closes_after_48_hours_except_for_a_supervisor(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $wash] = $this->braidsAndWash($salon);
        $this->finalise($salon['supervisor'], $order, 'Wash done, not recorded yet');

        $this->travel(49)->hours();

        $this->as($salon['bisi'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/order-items/{$wash->id}/executions")->assertForbidden()->assertJsonPath('code', 'LATE_WINDOW_CLOSED');
        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/order-items/{$wash->id}/executions")
            ->assertCreated()->assertJsonPath('data.late', true);
    }

    public function test_late_work_on_a_billed_line_earns_credit(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $wash] = $this->braidsAndWash($salon);
        $this->finalise($salon['supervisor'], $order, 'Wash done, not recorded yet');
        $this->assertSame(0, LedgerEntry::query()->withoutGlobalScopes()->where('employee_id', $this->profileOf($salon['bisi'])->id)->count());

        $this->record($salon['bisi'], $wash);

        $row = LedgerEntry::query()->withoutGlobalScopes()->where('employee_id', $this->profileOf($salon['bisi'])->id)->sole();
        $this->assertSame([300_000, 10_000], [$row->allocated_kobo, $row->share_bp]);
    }

    public function test_a_correction_after_the_bill_supersedes_the_credit_and_writes_new_rows(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->braidsAndWash($salon, recordWash: true);
        $this->finalise($salon['cashier'], $order);
        $work = Execution::query()->withoutGlobalScopes()->where('order_item_id', $braids->id)->sole();
        [$ada, $chi] = [$this->profileOf($salon['ada'])->id, $this->profileOf($salon['chi'])->id];

        $this->as($salon['supervisor'])->postJson("api/v1/executions/{$work->id}/correct", [
            'employee_ids' => [$ada, $chi], 'primary_employee_id' => $ada, 'reason' => 'Chi helped',
        ])->assertOk();

        $line = InvoiceLine::query()->where('order_item_id', $braids->id)->sole();
        $rows = LedgerEntry::query()->withoutGlobalScopes()->where('invoice_line_id', $line->id)->orderBy('id')->get();
        $current = $rows->whereNull('superseded_at');
        $this->assertSame([1_000_000, 1_000_000], $current->pluck('allocated_kobo')->values()->all());
        $this->assertSame(1, $rows->whereNotNull('superseded_at')->count());
        $this->assertSame($line->net_kobo, (int) $current->sum('allocated_kobo'));
    }

    public function test_staff_join_or_change_people_after_the_bill_only_through_a_supervisor(): void
    {
        $salon = $this->salonWithStaff();
        [$order, $braids] = $this->braidsAndWash($salon, recordWash: true);
        $this->finalise($salon['cashier'], $order);
        $work = Execution::query()->withoutGlobalScopes()->where('order_item_id', $braids->id)->sole();

        $this->as($salon['chi'])->postJson("api/v1/executions/{$work->id}/join")->assertForbidden();
        $this->as($salon['ada'])->putJson("api/v1/executions/{$work->id}/contributors", ['employee_ids' => [$this->profileOf($salon['ada'])->id, $this->profileOf($salon['chi'])->id]])
            ->assertForbidden();
        $this->assertSame(1, ExecutionContributor::query()->where('execution_id', $work->id)->count());
    }

    public function test_staff_still_see_a_visit_billed_within_the_window_without_any_bill_data(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->braidsAndWash($salon, recordWash: true);
        $this->finalise($salon['cashier'], $order);

        $this->as($salon['chi'])->getJson("api/v1/orders/{$order->id}")->assertOk()->assertJsonMissingPath('data.invoice')->assertJsonMissingPath('data.subtotal_kobo');
        $this->as($salon['chi'])->getJson('api/v1/orders?filter[status]=recently_billed')->assertOk()->assertJsonPath('data.0.id', $order->id);
        $this->as($salon['chi'])->getJson('api/v1/orders?filter[status]=finalised')->assertOk()->assertJsonPath('data', []);

        $this->travel(49)->hours();
        $this->as($salon['chi'])->getJson("api/v1/orders/{$order->id}")->assertNotFound();
        $this->as($salon['chi'])->getJson('api/v1/orders?filter[status]=recently_billed')->assertOk()->assertJsonPath('data', []);
    }

    public function test_an_extra_service_asked_for_after_the_bill_shows_as_r7_and_waits_for_an_amendment(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->braidsAndWash($salon, recordWash: true);
        $this->finalise($salon['cashier'], $order);

        $itemId = $this->as($salon['ada'])->postJson("api/v1/orders/{$order->id}/additional-requests", ['catalogue_item_id' => $this->service($salon['business'], 'Deep conditioning', 500_000)->id])
            ->assertCreated()->json('data.items.2.id');

        $this->as($salon['owner'])->getJson("api/v1/orders/{$order->id}/reconciliation")->assertOk()->assertJsonFragment(['code' => 'R7', 'order_item_id' => $itemId]);
        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$itemId}/approve")->assertStatus(409)->assertJsonPath('code', 'AMENDMENT_REQUIRED');
        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$itemId}/reject", ['reason' => 'Already paid and gone'])->assertOk();
    }

    public function test_work_on_a_removed_service_is_r4_until_a_supervisor_decides(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $wash] = $this->braidsAndWash($salon);
        $work = $this->workOnRemovedService($salon, $wash);

        $this->finaliseOverApi($salon['cashier'], $order)->assertStatus(409)->assertJsonPath('data.discrepancies.0.code', 'R4');
        $this->as($salon['bisi'])->postJson("api/v1/order-items/{$wash->id}/reconciliation-decision", ['decision' => 'reinstate', 'reason' => 'It was done'])->assertForbidden();
        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$wash->id}/reconciliation-decision", ['decision' => 'reinstate', 'reason' => 'It was done'])
            ->assertOk()->assertJsonPath('data.items.1.status', 'requested');

        $this->assertSame($work->id, ReconciliationDecision::query()->withoutGlobalScopes()->sole()->execution_id);
        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$wash->id}/reconciliation-decision", ['decision' => 'reinstate', 'reason' => 'Again'])
            ->assertStatus(422)->assertJsonPath('code', 'NOT_NEEDED');
        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/invoice-preview")->assertOk()->assertJsonPath('data.can_finalise', true)->assertJsonPath('data.breakdown.total_kobo', 2_300_000);
    }

    public function test_confirming_the_cancellation_clears_r4_and_keeps_the_work_off_the_bill(): void
    {
        $salon = $this->salonWithStaff();
        [$order, , $wash] = $this->braidsAndWash($salon);
        $this->workOnRemovedService($salon, $wash);

        $this->as($salon['supervisor'])->postJson("api/v1/order-items/{$wash->id}/reconciliation-decision", ['decision' => 'confirm_cancellation', 'reason' => 'Customer refused it'])->assertOk();

        $this->finaliseOverApi($salon['cashier'], $order, 2_000_000)->assertCreated()->assertJsonCount(1, 'data.revisions.0.lines');
    }

    public function test_an_exception_is_marked_reviewed_once_and_changes_nothing_else(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->braidsAndWash($salon);
        $this->finalise($salon['supervisor'], $order, 'Wash done, not recorded yet');
        $row = $this->as($salon['owner'])->getJson('api/v1/exceptions?filter[reviewed]=no')->assertOk()->json('data.0');

        $this->as($salon['owner'])->postJson('api/v1/exceptions/review', ['subject_type' => $row['subject_type'], 'subject_id' => $row['subject_id'], 'note' => 'Spoke to Chi'])
            ->assertCreated()->assertJsonPath('data.0.review.note', 'Spoke to Chi');
        $this->as($salon['owner'])->postJson('api/v1/exceptions/review', ['subject_type' => $row['subject_type'], 'subject_id' => $row['subject_id']])->assertStatus(409);
        $this->as($salon['owner'])->postJson('api/v1/exceptions/review', ['subject_type' => ExceptionReview::LATE_WORK, 'subject_id' => 999])->assertNotFound();
        $this->as($salon['owner'])->getJson('api/v1/exceptions?filter[reviewed]=no')->assertOk()->assertJsonPath('data', []);
        $this->as($salon['cashier'])->getJson('api/v1/exceptions')->assertForbidden();
    }

    /**
     * Braids ₦20,000 recorded by Ada, and a wash ₦3,000 (recorded by Bisi only when asked).
     *
     * @param  array<string, mixed>  $salon
     * @return array{0: ServiceOrder, 1: OrderItem, 2: OrderItem}
     */
    private function braidsAndWash(array $salon, bool $recordWash = false): array
    {
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id],
        ]);
        [$braids, $wash] = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
        $this->record($salon['ada'], $braids);

        if ($recordWash) {
            $this->record($salon['bisi'], $wash);
        }

        return [$order, $braids, $wash];
    }

    /**
     * R4 cannot be reached through the P3 actions while the visit is open
     * (P4 plan R4); it arises when a billed visit is reopened by a void in
     * P5. This fixture writes the state directly.
     *
     * @param  array<string, mixed>  $salon
     */
    private function workOnRemovedService(array $salon, OrderItem $item): Execution
    {
        return app(CurrentBusiness::class)->within($salon['business']->id, function () use ($salon, $item): Execution {
            $item->forceFill(['status' => ItemStatus::Cancelled, 'cancelled_by' => $salon['cashier']->id, 'cancelled_at' => now(), 'cancel_reason' => 'Removed'])->save();
            $work = Execution::query()->create([
                'order_item_id' => $item->id, 'status' => ExecutionStatus::Confirmed, 'submitted_by' => $salon['bisi']->id,
                'submitted_at' => now(), 'allocation_method' => 'equal',
            ]);
            ExecutionContributor::query()->create([
                'execution_id' => $work->id, 'employee_id' => $this->profileOf($salon['bisi'])->id, 'is_primary' => true, 'share_bp' => 10_000, 'joined_via' => JoinedVia::Submit,
            ]);

            return $work;
        });
    }
}
