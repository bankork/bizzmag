<?php

namespace Tests\Feature\Api\V1\Bonus;

use App\Domain\Audit\AuditEvent;
use App\Domain\Bonus\Models\BonusAdjustment;
use App\Domain\Bonus\Models\BonusCalculation;
use App\Domain\Bonus\Models\BonusPayment;
use App\Domain\Execution\Models\Execution;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBonuses;

/**
 * The bonus lifecycle (SRS §6.9, §14.9, §14.21, §14.24, E6).
 */
class BonusLifecycleTest extends ApiTestCase
{
    use BuildsBonuses;

    /** @var array<string, mixed> */
    private array $salon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->salon = $this->salonWithStaff();
    }

    public function test_scenario_14_9_five_percent_of_four_hundred_thousand_is_calculated_approved_and_paid_once(): void
    {
        $this->onDay('2026-06-15');
        $this->billedService($this->salon, 40_000_000, [$this->salon['ada']]);

        $this->onDay('2026-07-02');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $run = $this->calculate($this->salon['supervisor'], $rule, '2026-06-01')->assertCreated()->json('data');

        $this->assertSame('June 2026', $run['period']['label']);
        $line = $this->lineFor($run, $this->salon['ada']);
        $this->assertSame(['calculated', 40_000_000, 2_000_000, 2_000_000], [$line['status'], $line['basis_value'], $line['formula_kobo'], $line['payable_kobo']]);

        $this->decide($this->salon['owner'], $line['id'], 'approve')->assertOk()->assertJsonPath('data.status', 'approved');

        $key = $this->idempotencyKey();
        $payout = ['paid_on' => '2026-07-02', 'method' => 'transfer', 'reference' => 'GTB 0042'];
        $this->decide($this->salon['owner'], $line['id'], 'pay', $payout, $key)->assertOk()
            ->assertJsonPath('data.status', 'paid')->assertJsonPath('data.payment.amount_kobo', 2_000_000)->assertJsonPath('data.payment.method', 'transfer');
        $this->decide($this->salon['owner'], $line['id'], 'pay', $payout, $key)->assertOk();
        $this->decide($this->salon['owner'], $line['id'], 'pay', $payout)->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');

        $this->assertSame(1, BonusPayment::query()->withoutGlobalScopes()->count());
        $this->assertSame(['bonus.calculated', 'bonus.approved', 'bonus.paid'], AuditEvent::query()->where('action', 'like', 'bonus.%')->orderBy('id')->pluck('action')->all());

        $this->as($this->salon['owner'])->getJson("api/v1/bonus-calculations/{$line['id']}")->assertOk()
            ->assertJsonPath('data.inputs_summary.count', 1)
            ->assertJsonPath('data.inputs_summary.allocated_kobo', 40_000_000)
            ->assertJsonPath('data.inputs_summary.by_service.0.bills', 1)
            ->assertJsonPath('data.inputs_summary.by_service.0.allocated_kobo', 40_000_000)
            ->assertJsonMissingPath('data.inputs');
        $this->as($this->salon['owner'])->getJson("api/v1/bonus-calculations/{$line['id']}/inputs?per_page=10")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.allocated_kobo', 40_000_000)
            ->assertJsonPath('meta.pagination.total', 1);
    }

    public function test_scenario_14_9_a_calculated_bonus_is_voided_with_a_reason_and_recalculating_replaces_only_calculated_bonuses(): void
    {
        $this->onDay('2026-06-10');
        $this->billedService($this->salon, 10_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 20_000_000, [$this->salon['bisi']]);
        $this->billedService($this->salon, 30_000_000, [$this->salon['chi']]);

        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $run = $this->calculate($this->salon['supervisor'], $rule, '2026-06-01')->json('data');
        [$ada, $bisi, $chi] = [$this->lineFor($run, $this->salon['ada']), $this->lineFor($run, $this->salon['bisi']), $this->lineFor($run, $this->salon['chi'])];

        $this->decide($this->salon['owner'], $ada['id'], 'void')->assertStatus(422);
        $this->decide($this->salon['owner'], $ada['id'], 'void', ['reason' => 'Left before month end'])->assertOk()
            ->assertJsonPath('data.status', 'voided')->assertJsonPath('data.void_reason', 'Left before month end');
        $this->decide($this->salon['owner'], $bisi['id'], 'approve')->assertOk();

        $again = $this->calculate($this->salon['supervisor'], $rule, '2026-06-01')->assertCreated()->json('data');

        $this->assertSame('Recalculated', BonusCalculation::query()->withoutGlobalScopes()->find($chi['id'])->void_reason);
        $this->assertSame('approved', BonusCalculation::query()->withoutGlobalScopes()->find($bisi['id'])->status->value);
        $this->assertSame($bisi['id'], $this->lineFor($again, $this->salon['bisi'])['id'], 'The approved bonus is kept as it is.');
        $this->assertNotSame($chi['id'], $this->lineFor($again, $this->salon['chi'])['id']);
        $this->assertSame('calculated', $this->lineFor($again, $this->salon['ada'])['status'], 'A voided bonus is worked out again.');
        $this->assertSame([$ada['id']], array_column($again['voided'], 'id'), 'Lines replaced by the recalculation are not listed as voided by a person.');
    }

    public function test_scenario_14_24_the_person_who_calculated_cannot_approve_and_the_owner_is_exempt_and_flagged(): void
    {
        $this->onDay('2026-06-10');
        $this->billedService($this->salon, 10_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 10_000_000, [$this->salon['bisi']]);

        $this->onDay('2026-07-01');
        app(CurrentBusiness::class)->within($this->salon['business']->id,
            fn () => $this->systemRole($this->salon['business'], SystemRole::Supervisor)->givePermissionTo('bonus.approve'));
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $run = $this->calculate($this->salon['supervisor'], $rule, '2026-06-01')->json('data');

        $this->decide($this->salon['supervisor'], $this->lineFor($run, $this->salon['ada'])['id'], 'approve')
            ->assertStatus(403)->assertJsonPath('code', 'SEGREGATION_OF_DUTIES');

        $own = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');
        $this->decide($this->salon['owner'], $this->lineFor($own, $this->salon['ada'])['id'], 'approve')->assertOk()
            ->assertJsonPath('data.approval_sod_exempt', true);
        $this->assertTrue(AuditEvent::query()->where('action', 'bonus.approved')->sole()->sod_exempt);
    }

    public function test_scenario_14_21_a_correction_to_a_paid_month_becomes_an_adjustment_in_the_next_month(): void
    {
        $this->onDay('2026-06-20');
        $order = $this->billedService($this->salon, 4_000_000, [$this->salon['ada'], $this->salon['bisi']]);

        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $june = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');
        $adaJune = $this->lineFor($june, $this->salon['ada']);
        $this->assertSame(100_000, $adaJune['payable_kobo'], '5% of ₦20,000');
        $this->payAll($june);

        $this->onDay('2026-07-05');
        $execution = Execution::query()->withoutGlobalScopes()->where('order_item_id', $this->itemOf($order)->id)->where('status', 'confirmed')->sole();
        $this->as($this->salon['supervisor'])->postJson("api/v1/executions/{$execution->id}/allocation", [
            'method' => 'custom', 'reason' => 'Bisi did most of the length',
            'shares' => [['employee_id' => $this->profileOf($this->salon['ada'])->id, 'share_bp' => 4500], ['employee_id' => $this->profileOf($this->salon['bisi'])->id, 'share_bp' => 5500]],
        ])->assertOk();

        $adjustments = BonusAdjustment::query()->withoutGlobalScopes()->orderBy('employee_id')->get();
        $this->assertSame([-10_000, 10_000], $adjustments->pluck('amount_kobo')->all(), 'Ada loses ₦2,000 of allocation (−₦100), Bisi gains it (+₦100).');
        $this->assertSame('2026-06-01', $adjustments->first()->origin_period_start);
        $this->assertSame('paid', BonusCalculation::query()->withoutGlobalScopes()->find($adaJune['id'])->status->value, 'A paid bonus never changes.');
        $this->as($this->salon['owner'])->getJson('api/v1/audit?action=bonus.adjustment_created')->assertOk()
            ->assertJsonFragment(['label' => 'Bonus adjustment', 'detail' => 'Ada, Stylists 5%, June 2026: -₦100.00']);

        $this->billedService($this->salon, 10_000_000, [$this->salon['ada']]);

        $this->onDay('2026-08-01');
        $july = $this->calculate($this->salon['owner'], $rule, '2026-07-01')->json('data');
        $adaJuly = $this->lineFor($july, $this->salon['ada']);
        $this->assertSame([500_000, -10_000, 490_000], [$adaJuly['formula_kobo'], $adaJuly['adjustments_kobo'], $adaJuly['payable_kobo']]);
        $this->assertSame(10_000, $this->lineFor($july, $this->salon['bisi'])['payable_kobo'], 'Bisi had no July work but is owed ₦100 from June.');

        $this->as($this->salon['owner'])->getJson('api/v1/bonus-adjustments')->assertOk()
            ->assertJsonPath('data.0.state', 'included')->assertJsonPath('data.0.origin_period.label', 'June 2026');
    }

    public function test_adjustments_larger_than_the_bonus_pay_nothing_and_the_rest_carries_forward(): void
    {
        $this->onDay('2026-06-20');
        $order = $this->billedService($this->salon, 60_000_000, [$this->salon['ada'], $this->salon['chi']]);

        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $this->payAll($this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data'));

        $this->onDay('2026-07-03');
        $execution = Execution::query()->withoutGlobalScopes()->where('order_item_id', $this->itemOf($order)->id)->where('status', 'confirmed')->sole();
        $this->as($this->salon['supervisor'])->postJson("api/v1/executions/{$execution->id}/allocation", [
            'method' => 'custom', 'reason' => 'Chi did the whole style',
            'shares' => [['employee_id' => $this->profileOf($this->salon['ada'])->id, 'share_bp' => 500], ['employee_id' => $this->profileOf($this->salon['chi'])->id, 'share_bp' => 9500]],
        ])->assertOk();
        $this->assertSame(-1_350_000, (int) BonusAdjustment::query()->withoutGlobalScopes()->where('employee_id', $this->profileOf($this->salon['ada'])->id)->sum('amount_kobo'));

        $this->billedService($this->salon, 20_000_000, [$this->salon['ada']]);

        $this->onDay('2026-08-01');
        $july = $this->calculate($this->salon['owner'], $rule, '2026-07-01')->json('data');
        $adaJuly = $this->lineFor($july, $this->salon['ada']);
        $this->assertSame([1_000_000, -1_350_000, 0, -350_000], [$adaJuly['formula_kobo'], $adaJuly['adjustments_kobo'], $adaJuly['payable_kobo'], $adaJuly['carry_forward_kobo']]);

        $this->decide($this->salon['owner'], $adaJuly['id'], 'approve')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.payment', null);
        $carry = BonusAdjustment::query()->withoutGlobalScopes()->where('kind', 'carry_forward')->sole();
        $this->assertSame([-350_000, '2026-07-01', null], [$carry->amount_kobo, $carry->origin_period_start, $carry->linked_calculation_id]);
    }

    public function test_money_collected_after_the_calculation_does_not_change_a_collected_bonus_and_corrections_use_the_saved_share(): void
    {
        $this->onDay('2026-06-20');
        $order = $this->billedService($this->salon, 2_000_000, [$this->salon['ada'], $this->salon['bisi']]);
        $this->pay($this->salon['cashier'], $order, 1_000_000, PaymentMethod::Cash);

        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], ['basis' => 'collected', 'formula' => ['type' => 'percentage', 'rate_bp' => 1000]], 'Collected 10%');
        $june = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');
        $ada = $this->lineFor($june, $this->salon['ada']);
        $this->assertSame([500_000, 50_000], [$ada['basis_value'], $ada['payable_kobo']], 'Half of the bill was paid: ₦5,000 collected, 10% is ₦500.');
        $this->decide($this->salon['owner'], $ada['id'], 'approve')->assertOk();

        $this->pay($this->salon['cashier'], $order, 1_000_000, PaymentMethod::Cash);
        $this->assertSame(50_000, BonusCalculation::query()->withoutGlobalScopes()->find($ada['id'])->payable_kobo);

        $execution = Execution::query()->withoutGlobalScopes()->where('order_item_id', $this->itemOf($order)->id)->where('status', 'confirmed')->sole();
        $this->as($this->salon['supervisor'])->postJson("api/v1/executions/{$execution->id}/allocation", [
            'method' => 'custom', 'reason' => 'Agreed split',
            'shares' => [['employee_id' => $this->profileOf($this->salon['ada'])->id, 'share_bp' => 6000], ['employee_id' => $this->profileOf($this->salon['bisi'])->id, 'share_bp' => 4000]],
        ])->assertOk();

        $this->assertSame(10_000, BonusAdjustment::query()->withoutGlobalScopes()->sole()->amount_kobo,
            'Ada now has ₦12,000 allocated; at the saved half paid that is ₦6,000 collected and ₦600 at 10%, so +₦100 (not +₦700 at today\'s full payment).');
    }

    public function test_a_change_to_a_calculated_period_blocks_approval_until_it_is_calculated_again(): void
    {
        $this->onDay('2026-06-20');
        $order = $this->billedService($this->salon, 4_000_000, [$this->salon['ada'], $this->salon['bisi']]);

        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $run = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');

        $execution = Execution::query()->withoutGlobalScopes()->where('order_item_id', $this->itemOf($order)->id)->where('status', 'confirmed')->sole();
        $this->as($this->salon['supervisor'])->postJson("api/v1/executions/{$execution->id}/allocation", [
            'method' => 'custom', 'reason' => 'Agreed split',
            'shares' => [['employee_id' => $this->profileOf($this->salon['ada'])->id, 'share_bp' => 7000], ['employee_id' => $this->profileOf($this->salon['bisi'])->id, 'share_bp' => 3000]],
        ])->assertOk();

        $this->as($this->salon['owner'])->getJson("api/v1/bonus-runs/{$run['id']}")->assertJsonPath('data.totals.inputs_changed', 2);
        $this->decide($this->salon['owner'], $this->lineFor($run, $this->salon['ada'])['id'], 'approve')->assertStatus(409)->assertJsonPath('code', 'BONUS_INPUTS_CHANGED');
        $this->assertSame(0, BonusAdjustment::query()->withoutGlobalScopes()->count(), 'Nothing was settled, so nothing is adjusted.');

        $again = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');
        $this->assertSame(140_000, $this->lineFor($again, $this->salon['ada'])['payable_kobo']);
        $this->as($this->salon['owner'])->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/bonus-runs/{$again['id']}/approve")->assertOk()->assertJsonPath('data.totals.approved', 2);
    }

    public function test_a_period_must_be_over_the_rule_switched_on_and_a_week_start_on_a_monday(): void
    {
        $this->onDay('2026-06-30');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $weekly = $this->createRule($this->salon['owner'], ['period' => 'weekly', ...$this->fivePercent()], 'Weekly 5%');

        $this->calculate($this->salon['owner'], $rule, '2026-06-01')->assertStatus(409)->assertJsonPath('code', 'PERIOD_NOT_ENDED');
        $this->calculate($this->salon['owner'], $rule, '2026-05-02')->assertStatus(422)->assertJsonValidationErrors('period_start');
        $this->calculate($this->salon['owner'], $weekly, '2026-06-16')->assertStatus(422)->assertJsonValidationErrors('period_start');
        $this->calculate($this->salon['owner'], $weekly, '2026-06-29')->assertStatus(409)->assertJsonPath('code', 'PERIOD_NOT_ENDED');
        $this->calculate($this->salon['owner'], $weekly, '2026-06-08')->assertCreated()->assertJsonPath('data.period.label', 'Week of 8 Jun 2026');

        $this->as($this->salon['owner'])->postJson("api/v1/bonus-rules/{$rule}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->calculate($this->salon['owner'], $rule, '2026-05-01')->assertStatus(409)->assertJsonPath('code', 'RULE_INACTIVE');
    }

    public function test_people_below_a_minimum_are_listed_with_the_reason_and_get_no_bonus(): void
    {
        $this->onDay('2026-06-10');
        $this->billedService($this->salon, 30_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 5_000_000, [$this->salon['bisi']]);
        $this->billedService($this->salon, 5_000_000, [$this->salon['bisi']]);

        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], [...$this->fivePercent(), 'minimums' => ['service_count' => 2]]);
        $run = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');

        $this->assertSame(['Bisi'], array_column(array_column($run['lines'], 'employee'), 'name'));
        $this->assertEquals([['employee_id' => $this->profileOf($this->salon['ada'])->id, 'name' => 'Ada', 'basis' => 30_000_000,
            'unmet_minimums' => [['measure' => 'service_count', 'required' => 2, 'actual' => 1]]]], $run['not_qualified']);
    }

    public function test_rule_filters_limit_the_categories_and_people_counted(): void
    {
        $this->onDay('2026-06-10');
        $nails = $this->category($this->salon['business'], 'Nails');
        $manicure = $this->service($this->salon['business'], 'Gel manicure', 1_000_000, ['category_id' => $nails->id]);
        $order = $this->openVisit($this->salon['business'], $this->salon['cashier'], [['catalogue_item_id' => $manicure->id]]);
        $this->record($this->salon['ada'], $this->firstItem($order));
        $this->finalise($this->salon['cashier'], $order->refresh());
        $this->billedService($this->salon, 9_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 2_000_000, [$this->salon['supervisor']]);

        $this->onDay('2026-07-01');
        $employee = $this->systemRole($this->salon['business'], SystemRole::Employee);
        $rule = $this->createRule($this->salon['owner'], [...$this->fivePercent(), 'filters' => ['category_ids' => [$nails->id], 'role_ids' => [$employee->id]]], 'Nails 5%');
        $run = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');

        $this->assertCount(1, $run['lines']);
        $this->assertSame([1_000_000, 50_000], [$run['lines'][0]['basis_value'], $run['lines'][0]['payable_kobo']]);
    }

    public function test_editing_a_rule_makes_a_new_version_and_earlier_bonuses_keep_theirs(): void
    {
        $this->onDay('2026-06-10');
        $this->billedService($this->salon, 10_000_000, [$this->salon['ada']]);
        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $line = $this->lineFor($this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data'), $this->salon['ada']);
        $this->decide($this->salon['owner'], $line['id'], 'approve')->assertOk();

        $this->as($this->salon['owner'])->patchJson("api/v1/bonus-rules/{$rule}", ['name' => 'Stylists 7%', 'definition' => ['period' => 'monthly', 'basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 700]]])
            ->assertOk()->assertJsonPath('data.version_no', 2)->assertJsonCount(2, 'data.versions');

        $this->as($this->salon['owner'])->getJson("api/v1/bonus-calculations/{$line['id']}")->assertJsonPath('data.version_no', 1)->assertJsonPath('data.payable_kobo', 500_000);
    }

    public function test_a_bad_rule_is_refused_naming_the_field(): void
    {
        $this->as($this->salon['owner'])->postJson('api/v1/bonus-rules', ['name' => 'Bad', 'definition' => ['period' => 'monthly', 'basis' => 'count', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]]])
            ->assertStatus(422)->assertJsonValidationErrors('definition.formula.type');

        $other = $this->installSalon('Another Salon', 'other@salon.test');
        $foreign = $this->category($other['business'], 'Theirs');
        $this->as($this->salon['owner'])->postJson('api/v1/bonus-rules', ['name' => 'Foreign', 'definition' => [...$this->fivePercent(), 'period' => 'monthly', 'filters' => ['category_ids' => [$foreign->id]]]])
            ->assertStatus(422)->assertJsonValidationErrors('definition.filters.category_ids');
    }

    public function test_try_it_shows_the_tiered_example_without_saving(): void
    {
        $this->as($this->salon['owner'])->postJson('api/v1/bonus-rules/preview', ['sample' => 60_000_000, 'definition' => [
            'period' => 'monthly', 'basis' => 'allocated',
            'formula' => ['type' => 'tiered', 'tiers' => [['from' => 0, 'rate_bp' => 0], ['from' => 30_000_000, 'rate_bp' => 300], ['from' => 50_000_000, 'rate_bp' => 500]]],
        ]])->assertOk()->assertJsonPath('data.formula_kobo', 1_100_000);

        $this->assertDatabaseCount('bonus_rules', 0);
    }

    public function test_staff_see_only_their_own_bonuses_once_approved_or_paid(): void
    {
        $this->onDay('2026-06-10');
        $this->billedService($this->salon, 10_000_000, [$this->salon['ada']]);
        $this->billedService($this->salon, 10_000_000, [$this->salon['bisi']]);
        $this->onDay('2026-07-01');
        $rule = $this->createRule($this->salon['owner'], $this->fivePercent());
        $run = $this->calculate($this->salon['owner'], $rule, '2026-06-01')->json('data');

        $this->as($this->salon['ada'])->getJson('api/v1/bonuses/mine')->assertOk()->assertJsonCount(0, 'data');

        $this->decide($this->salon['owner'], $this->lineFor($run, $this->salon['ada'])['id'], 'approve')->assertOk();
        $this->decide($this->salon['owner'], $this->lineFor($run, $this->salon['bisi'])['id'], 'approve')->assertOk();

        $mine = $this->as($this->salon['ada'])->getJson('api/v1/bonuses/mine')->assertOk()->json('data');
        $this->assertSame(['Ada'], array_column(array_column($mine, 'employee'), 'name'));

        $this->as($this->salon['ada'])->getJson("api/v1/bonus-calculations/{$mine[0]['id']}")->assertForbidden();
        $this->as($this->salon['ada'])->getJson('api/v1/bonus-rules')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function payAll(array $run): void
    {
        foreach ($run['lines'] as $line) {
            $this->decide($this->salon['owner'], $line['id'], 'approve')->assertOk();
            $this->decide($this->salon['owner'], $line['id'], 'pay', ['paid_on' => now()->toDateString(), 'method' => 'cash'])->assertOk();
        }
    }
}
