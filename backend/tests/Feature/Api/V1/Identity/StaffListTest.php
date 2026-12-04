<?php

namespace Tests\Feature\Api\V1\Identity;

use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsBonuses;

/**
 * Admin › Staff: the list in groups by built-in role, with each group's
 * size, the figures above it and the services each person was credited
 * with this month.
 */
class StaffListTest extends ApiTestCase
{
    use BuildsBonuses;

    public function test_the_staff_list_is_grouped_counted_and_shows_this_months_services(): void
    {
        $salon = $this->salonWithStaff();
        $this->onDay('2026-11-10');
        $this->billedService($salon, 1_000_000, [$salon['ada'], $salon['bisi']]);
        $salon['chi']->forceFill(['is_active' => false])->save();

        $list = $this->as($salon['owner'])->getJson('api/v1/users?filter[group]=salon_work')->assertOk();

        $this->assertSame(['Ada', 'Bisi'], array_column($list->json('data'), 'name'));
        $this->assertSame([1, 1], array_column($list->json('data'), 'services_this_month'));
        $list->assertJsonPath('meta.counts', ['everyone' => 5, 'salon_work' => 2, 'desk' => 1, 'leads' => 2, 'disabled' => 1])
            ->assertJsonPath('meta.summary.services_this_month', 2)
            ->assertJsonPath('meta.summary.credited_people', 2)
            ->assertJsonPath('meta.summary.accounts', 6);

        $this->assertSame(['Chi'], array_column($this->as($salon['owner'])->getJson('api/v1/users?filter[group]=disabled')->json('data'), 'name'));
        $this->as($salon['owner'])->getJson('api/v1/users')->assertJsonPath('meta.pagination.total', 6);
        $this->as($salon['owner'])->getJson('api/v1/users?filter[group]=other')->assertUnprocessable();
    }
}
