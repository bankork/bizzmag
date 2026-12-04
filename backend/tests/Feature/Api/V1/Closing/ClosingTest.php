<?php

namespace Tests\Feature\Api\V1\Closing;

use App\Domain\Audit\AuditEvent;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\CashierClosingLine;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Notifications\Models\InAppNotification;
use App\Domain\Payments\Models\PaymentMethod;
use App\Models\User;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * Cashier closing (SRS §4.16, §7.6.6, §14.8): expected figures from the
 * person's own events, the declaration and its discrepancies, the money
 * block after submission (RR-15), the rejected-transfer exclusion (RR-16),
 * returns, approval, reopening and segregation of duties.
 */
class ClosingTest extends ApiTestCase
{
    use BuildsClosings;

    public function test_scenario_14_8_a_cash_shortage_needs_a_note_then_submit_blocks_money_a_supervisor_approves_and_only_the_owner_reopens(): void
    {
        $salon = $this->salonWithStaff();
        $kemi = $salon['cashier'];
        $this->pay($kemi, $this->visitToPay($salon), 3_000_000);
        $this->pay($kemi, $this->visitToPay($salon), 2_000_000);
        $this->pay($kemi, $this->visitToPay($salon), 3_000_000, PaymentMethod::Pos, 'POS 1');
        $this->pay($kemi, $this->visitToPay($salon), 2_000_000, PaymentMethod::Transfer, 'GTB FUNKE');
        $later = $this->visitToPay($salon);

        $this->as($kemi)->getJson('api/v1/closings/mine')->assertOk()
            ->assertJsonPath('data.closing.status', 'draft')
            ->assertJsonPath('data.closing.lines.0.expected_kobo', 5_000_000)
            ->assertJsonPath('data.closing.lines.1.expected_kobo', 3_000_000)
            ->assertJsonPath('data.closing.lines.2.expected_kobo', 2_000_000)
            ->assertJsonPath('data.closing.transfers.0.status', 'unverified');

        $closing = $this->closingOf($kemi);
        $declaration = ['declared_cash_kobo' => 4_800_000, 'declared_pos_kobo' => 3_000_000, 'transfers_confirmed' => true];

        $this->submitClosing($kemi, $closing, $declaration)->assertStatus(422)->assertJsonPath('code', 'DISCREPANCY_NOTE_REQUIRED');
        $this->assertSame(0, CashierClosingLine::query()->count());

        $this->submitClosing($kemi, $closing, $declaration + ['note' => 'Gave ₦2,000 change twice'])->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.frozen', true)
            ->assertJsonPath('data.lines.0.discrepancy_kobo', -200_000)
            ->assertJsonPath('data.discrepancy_kobo', -200_000);

        $this->payOverApi($kemi, $later, 100_000)->assertStatus(409)->assertJsonPath('code', 'CLOSING_SUBMITTED');
        $this->as($kemi)->patchJson("api/v1/closings/{$closing->id}", ['version' => $closing->refresh()->version, 'declared_cash_kobo' => 5_000_000])
            ->assertStatus(409)->assertJsonPath('code', 'CLOSING_NOT_EDITABLE');

        $this->decideClosing($salon['supervisor'], $closing, 'approve')->assertOk()->assertJsonPath('data.status', 'approved');
        $this->decideClosing($salon['supervisor'], $closing, 'reopen', 'Recount')->assertForbidden();
        $this->decideClosing($salon['owner'], $closing, 'reopen', 'The ₦2,000 was found in the drawer')->assertOk()->assertJsonPath('data.status', 'draft');

        $this->payOverApi($kemi, $later, 100_000)->assertCreated();
        $this->assertSame(['closing.submitted', 'closing.approved', 'closing.reopened'],
            AuditEvent::query()->where('subject_type', 'cashier_closing')->orderBy('id')->pluck('action')->all());
    }

    public function test_a_reversal_or_refund_counts_against_the_person_who_made_it_and_a_rejected_transfer_is_left_out(): void
    {
        $salon = $this->salonWithStaff();
        $cash = $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $transfer = $this->pay($salon['cashier'], $this->visitToPay($salon), 1_500_000, PaymentMethod::Transfer, 'KUDA OLU');
        $refunded = $this->visitToPay($salon);
        $this->pay($salon['cashier'], $refunded, 3_000_000, PaymentMethod::Pos);

        $this->as($salon['supervisor'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$cash->id}/reverse", ['reason' => 'Entered on the wrong visit'])->assertOk();
        $this->refund($salon['supervisor'], $refunded, 500_000, PaymentMethod::Cash);
        $this->as($salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/payments/{$transfer->id}/reject-transfer", ['reason' => 'Not in the account'])->assertOk();

        $cashier = $this->as($salon['cashier'])->getJson('api/v1/closings/mine')->assertOk();
        $cashier->assertJsonPath('data.closing.lines.0.expected_kobo', 1_000_000)
            ->assertJsonPath('data.closing.lines.1.expected_kobo', 3_000_000)
            ->assertJsonPath('data.closing.lines.2.expected_kobo', 1_500_000)
            ->assertJsonPath('data.closing.transfers.0.status', 'rejected');

        $this->as($salon['supervisor'])->getJson('api/v1/closings/mine')->assertOk()
            ->assertJsonPath('data.closing.lines.0.expected_kobo', -1_500_000)
            ->assertJsonPath('data.closing.lines.1.expected_kobo', 0);

        $this->assertFalse(CashierClosing::query()->withoutGlobalScopes()->where('user_id', $salon['owner']->id)->exists());
    }

    public function test_an_opening_float_is_taken_off_the_cash_count_and_pos_and_transfers_must_be_declared(): void
    {
        $salon = $this->salonWithStaff();
        $this->pay($salon['cashier'], $this->visitToPay($salon), 2_000_000);
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000, PaymentMethod::Transfer, 'OPAY 22');
        $closing = $this->closingOf($salon['cashier']);

        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 2_500_000, 'opening_float_kobo' => 500_000])
            ->assertStatus(422)->assertJsonPath('code', 'DECLARATION_INCOMPLETE');
        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 2_500_000, 'opening_float_kobo' => 500_000, 'declared_pos_kobo' => 0])
            ->assertStatus(422)->assertJsonPath('code', 'DECLARATION_INCOMPLETE');

        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 2_500_000, 'opening_float_kobo' => 500_000, 'declared_pos_kobo' => 0, 'transfers_confirmed' => true])
            ->assertOk()->assertJsonPath('data.discrepancy_kobo', 0)->assertJsonPath('data.lines.0.declared_kobo', 2_000_000);
    }

    public function test_a_returned_closing_is_resubmitted_and_both_submissions_are_kept(): void
    {
        $salon = $this->salonWithStaff();
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $closing = $this->closingOf($salon['cashier']);
        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 900_000, 'declared_pos_kobo' => 0, 'note' => 'Short'])->assertOk();

        $this->decideClosing($salon['supervisor'], $closing, 'return')->assertStatus(422);
        $this->decideClosing($salon['supervisor'], $closing, 'return', 'Count the drawer again')->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertSame(1, InAppNotification::query()->withoutGlobalScopes()->where('user_id', $salon['cashier']->id)->where('type', 'closing.returned')->count());
        $this->as($salon['owner'])->getJson('api/v1/audit?action=closing.returned')->assertOk()
            ->assertJsonPath('data.items.0.detail', $salon['cashier']->name.', '.now('Africa/Lagos')->format('D j M Y'))
            ->assertJsonPath('data.items.0.reason', 'Count the drawer again');

        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 1_000_000, 'declared_pos_kobo' => 0])->assertOk()
            ->assertJsonPath('data.submission_no', 2)
            ->assertJsonPath('data.discrepancy_kobo', 0)
            ->assertJsonCount(2, 'data.submissions')
            ->assertJsonPath('data.submissions.0.lines.0.discrepancy_kobo', -100_000)
            ->assertJsonPath('data.history.1.reason', 'Count the drawer again');
    }

    public function test_the_list_counts_each_state_and_says_how_often_a_count_matched_first_time(): void
    {
        $salon = $this->salonWithStaff();
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $closing = $this->closingOf($salon['cashier']);
        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 900_000, 'declared_pos_kobo' => 0, 'note' => 'Short'])->assertOk();

        $waiting = $this->as($salon['owner'])->getJson('api/v1/closings?filter[status]=submitted')->assertOk();
        $waiting->assertJsonPath('meta.counts.submitted', 1)
            ->assertJsonPath('meta.summary.net_difference_kobo', -100_000)
            ->assertJsonPath('meta.summary.short', 1)
            ->assertJsonPath('meta.summary.matched_first_time_percent', null);

        $this->decideClosing($salon['supervisor'], $closing, 'return', 'Count the drawer again')->assertOk();
        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 1_000_000, 'declared_pos_kobo' => 0])->assertOk();
        $this->decideClosing($salon['supervisor'], $closing, 'approve')->assertOk();

        $this->as($salon['owner'])->getJson('api/v1/closings')->assertOk()
            ->assertJsonPath('meta.counts.approved', 1)
            ->assertJsonPath('meta.counts.submitted', 0)
            ->assertJsonPath('meta.summary.net_difference_kobo', 0)
            ->assertJsonPath('meta.summary.matched_first_time_percent', 0);
    }

    public function test_nobody_approves_their_own_closing_except_the_owner_who_is_flagged(): void
    {
        $salon = $this->salonWithStaff();
        $this->pay($salon['supervisor'], $this->visitToPay($salon), 1_000_000);
        $this->pay($salon['owner'], $this->visitToPay($salon), 1_000_000);
        $own = $this->closingOf($salon['supervisor']);
        $owners = $this->closingOf($salon['owner']);
        $this->submitClosing($salon['supervisor'], $own, ['declared_cash_kobo' => 1_000_000, 'declared_pos_kobo' => 0])->assertOk();
        $this->submitClosing($salon['owner'], $owners, ['declared_cash_kobo' => 1_000_000, 'declared_pos_kobo' => 0])->assertOk();

        $this->decideClosing($salon['supervisor'], $own, 'approve')->assertForbidden()->assertJsonPath('code', 'SEGREGATION_OF_DUTIES');
        $this->decideClosing($salon['owner'], $owners, 'approve')->assertOk()->assertJsonPath('data.history.1.sod_exempt', true);
        $this->assertTrue((bool) AuditEvent::query()->where('action', 'closing.approved')->value('sod_exempt'));
    }

    public function test_a_submitted_day_blocks_only_that_day(): void
    {
        $salon = $this->salonWithStaff();
        $this->travelTo(now()->subDay()->setTime(12, 0));
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $this->submitClosing($salon['cashier'], $this->closingOf($salon['cashier']), ['declared_cash_kobo' => 1_000_000, 'declared_pos_kobo' => 0])->assertOk();
        $this->travelBack();

        $this->payOverApi($salon['cashier'], $this->visitToPay($salon), 1_000_000)->assertCreated();
        $this->assertSame(2, CashierClosing::query()->withoutGlobalScopes()->where('user_id', $salon['cashier']->id)->count());
    }

    public function test_the_approvers_list_is_paged_so_no_closing_is_left_out(): void
    {
        $salon = $this->salonWithStaff();
        $second = $this->staffMember($salon['business'], SystemRole::Cashier, ['name' => 'Emeka Cashier'], withProfile: false);
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $this->pay($second, $this->visitToPay($salon), 2_500_000);

        $first = $this->as($salon['supervisor'])->getJson('api/v1/closings?per_page=1')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination', ['page' => 1, 'per_page' => 1, 'total' => 2, 'last_page' => 2]);
        $second = $this->as($salon['supervisor'])->getJson('api/v1/closings?per_page=1&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination.page', 2);
        $this->assertNotSame($first->json('data.0.id'), $second->json('data.0.id'));

        $this->as($salon['supervisor'])->getJson('api/v1/closings?per_page=101')->assertStatus(422);
        $this->as($salon['supervisor'])->getJson('api/v1/closings')->assertOk()->assertJsonPath('meta.pagination.per_page', 25);
    }

    public function test_people_see_only_their_own_closing_and_approvers_see_the_list_and_the_day_pos_total(): void
    {
        $salon = $this->salonWithStaff();
        $second = $this->staffMember($salon['business'], SystemRole::Cashier, ['name' => 'Emeka Cashier'], withProfile: false);
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000, PaymentMethod::Pos);
        $this->pay($second, $this->visitToPay($salon), 2_500_000, PaymentMethod::Pos);
        $closing = $this->closingOf($salon['cashier']);
        $this->submitClosing($salon['cashier'], $closing, ['declared_cash_kobo' => 0, 'declared_pos_kobo' => 1_000_000])->assertOk();

        $this->as($second)->getJson("api/v1/closings/{$closing->id}")->assertNotFound();
        $this->as($second)->getJson('api/v1/closings')->assertForbidden();
        $this->as($second)->patchJson("api/v1/closings/{$closing->id}", ['version' => 1])->assertStatus(409)->assertJsonPath('code', 'CLOSING_NOT_EDITABLE');

        $this->as($salon['supervisor'])->getJson('api/v1/closings')->assertOk()->assertJsonCount(2, 'data');
        $this->as($salon['supervisor'])->getJson('api/v1/closings/pos-total')->assertOk()
            ->assertJsonPath('data.expected_kobo', 3_500_000)
            ->assertJsonPath('data.declared_kobo', 1_000_000)
            ->assertJsonPath('data.closings_submitted', 1)
            ->assertJsonPath('data.closings_total', 2);
    }

    public function test_saving_for_later_keeps_the_figures_and_refuses_a_stale_version(): void
    {
        $salon = $this->salonWithStaff();
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $closing = $this->closingOf($salon['cashier']);

        $this->as($salon['cashier'])->patchJson("api/v1/closings/{$closing->id}", ['version' => 1, 'declared_cash_kobo' => 700_000])
            ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.declared_cash_kobo', 700_000)->assertJsonPath('data.discrepancy_kobo', -300_000);
        $this->as($salon['cashier'])->patchJson("api/v1/closings/{$closing->id}", ['version' => 1, 'declared_cash_kobo' => 800_000])
            ->assertStatus(409)->assertJsonPath('code', 'STALE');
    }

    public function test_the_morning_reminder_tells_the_person_and_the_approvers_about_drafts_from_earlier_days(): void
    {
        $salon = $this->salonWithStaff();
        $this->travelTo(now()->subDays(2)->setTime(12, 0));
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);
        $this->travelBack();
        $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);

        $this->artisan('app:remind-closings')->assertSuccessful();

        $overdue = fn (User $user) => InAppNotification::query()->withoutGlobalScopes()->where('user_id', $user->id)->where('type', 'closing.overdue')->get();
        $this->assertCount(1, $overdue($salon['cashier']));
        $this->assertCount(1, $overdue($salon['supervisor']));
        // The app opens End of day for the person and Closings for the approver.
        $this->assertSame('self', $overdue($salon['cashier'])->first()->data['audience']);
        $this->assertSame('approver', $overdue($salon['supervisor'])->first()->data['audience']);
        $this->as($salon['cashier'])->getJson('api/v1/closings/mine')->assertOk()->assertJsonCount(1, 'data.earlier_drafts');
    }
}
