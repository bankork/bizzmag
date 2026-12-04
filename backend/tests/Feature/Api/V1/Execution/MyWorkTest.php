<?php

namespace Tests\Feature\Api\V1\Execution;

use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBonuses;

/**
 * Staff › My work: the person's own recorded work, narrowed to a part of
 * the calendar and to work done alone or with others (UI-010).
 */
class MyWorkTest extends ApiTestCase
{
    use BuildsBonuses;

    public function test_my_work_counts_the_period_and_filters_work_done_alone_or_shared(): void
    {
        $salon = $this->salonWithStaff();
        $this->onDay('2026-11-02');
        $this->billedService($salon, 1_000_000, [$salon['ada']], 'Cornrows');
        $this->onDay('2026-11-10');
        $this->billedService($salon, 1_000_000, [$salon['ada'], $salon['bisi']], 'Knotless braids');
        $this->billedService($salon, 1_000_000, [$salon['bisi']], 'Wig install');

        $week = $this->as($salon['ada'])->getJson('api/v1/executions/mine?period=week')->assertOk();
        $week->assertJsonPath('meta.summary', ['total' => 1, 'solo' => 0, 'shared' => 1]);
        $this->assertStringStartsWith('Knotless braids', $week->json('data.0.item_name'));
        $this->assertCount(1, $week->json('data'));

        $this->as($salon['ada'])->getJson('api/v1/executions/mine?period=month')->assertJsonPath('meta.summary', ['total' => 2, 'solo' => 1, 'shared' => 1]);

        $solo = $this->as($salon['ada'])->getJson('api/v1/executions/mine?period=month&kind=solo')->assertOk();
        $this->assertCount(1, $solo->json('data'));
        $this->assertStringStartsWith('Cornrows', $solo->json('data.0.item_name'));
        $solo->assertJsonPath('meta.summary.total', 2)->assertJsonPath('meta.pagination.total', 1);

        $this->as($salon['ada'])->getJson('api/v1/executions/mine?period=year')->assertUnprocessable();
    }

    public function test_a_supervisor_sees_one_persons_work_on_their_profile_and_staff_do_not(): void
    {
        $salon = $this->salonWithStaff();
        $this->onDay('2026-11-10');
        $this->billedService($salon, 1_000_000, [$salon['bisi']], 'Wig install');
        $bisi = $this->profileOf($salon['bisi'])->id;

        $work = $this->as($salon['supervisor'])->getJson("api/v1/performance/team/{$bisi}/work?period=month")->assertOk();
        $this->assertCount(1, $work->json('data'));
        $this->assertStringStartsWith('Wig install', $work->json('data.0.item_name'));
        $work->assertJsonPath('meta.summary', ['total' => 1, 'solo' => 1, 'shared' => 0]);

        $this->as($salon['supervisor'])->getJson("api/v1/performance/team/{$bisi}?period=month")->assertOk()->assertJsonCount(8, 'data.person.weeks');
        $this->as($salon['ada'])->getJson("api/v1/performance/team/{$bisi}/work")->assertForbidden();
        $this->as($salon['supervisor'])->getJson('api/v1/performance/team/999999/work')->assertNotFound();
    }
}
